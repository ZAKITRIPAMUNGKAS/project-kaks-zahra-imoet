<?php

namespace App\Support\Presentation;

/**
 * Vector geometry for native PowerPoint custom shapes.
 *
 * Every method returns a list of path operations in inches, relative to the
 * shape's own top-left corner. PptxDeck converts them to EMU and emits a
 * `<a:custGeom>` — the result stays a fully editable native shape, never a
 * rasterised image.
 *
 * A single routine (`roundedPolygon`) produces both the classic rounded corners
 * (convex fillets) and the inverted "cut-in" corners of the SERAP stepped mask
 * (reflex fillets), because the fillet direction follows the vertex turn.
 */
final class Geometry
{
    /**
     * Round every vertex of a closed polygon.
     *
     * Each fillet is a true circular arc: the circle is tangent to both edges,
     * its centre sits on the wedge bisector at R/sin(ψ/2) from the vertex, and
     * its sweep is always the short way to the next tangent point. Because the
     * centre placement is orientation-independent, the same routine produces
     * convex fillets (rounded outside corners) and reflex fillets (the inverted
     * "cut-in" corners of the SERAP mask) — only the sweep direction differs.
     *
     * @param  list<array{0: float, 1: float}>  $points  polygon outline, no repeated closing point
     * @param  float|list<float>  $radii  radius per vertex (inches), same order as $points
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function roundedPolygon(array $points, float|array $radii): array
    {
        $n = count($points);
        if ($n < 3) {
            return [];
        }

        $radii = is_array($radii) ? array_values($radii) : array_fill(0, $n, $radii);

        $arcs = [];
        for ($i = 0; $i < $n; $i++) {
            [$ax, $ay] = $points[($i + $n - 1) % $n];
            [$vx, $vy] = $points[$i];
            [$bx, $by] = $points[($i + 1) % $n];

            $inLength = hypot($vx - $ax, $vy - $ay);
            $outLength = hypot($bx - $vx, $by - $vy);
            if ($inLength < 1e-9 || $outLength < 1e-9) {
                $arcs[] = null;

                continue;
            }

            // Directions away from the vertex along each edge.
            $d1 = [($ax - $vx) / $inLength, ($ay - $vy) / $inLength];
            $d2 = [($bx - $vx) / $outLength, ($by - $vy) / $outLength];
            $cos = max(-1.0, min(1.0, $d1[0] * $d2[0] + $d1[1] * $d2[1]));
            $psi = acos($cos);

            $radius = max(0.0, (float) ($radii[$i] ?? 0));
            if ($radius < 1e-6 || $psi < 1e-4 || abs($psi - M_PI) < 1e-4) {
                $arcs[] = null;

                continue;
            }

            $half = $psi / 2;
            $trim = $radius / tan($half);
            $limit = 0.5 * min($inLength, $outLength);
            if ($trim > $limit) {
                // Shrink the fillet instead of eating the whole edge.
                $trim = $limit;
                $radius = $trim * tan($half);
            }

            $bisector = [$d1[0] + $d2[0], $d1[1] + $d2[1]];
            $bisLength = hypot($bisector[0], $bisector[1]);
            if ($bisLength < 1e-9) {
                $arcs[] = null;

                continue;
            }
            $bisector = [$bisector[0] / $bisLength, $bisector[1] / $bisLength];

            $centreDistance = $radius / sin($half);
            $cx = $vx + $bisector[0] * $centreDistance;
            $cy = $vy + $bisector[1] * $centreDistance;

            $p0 = [$vx + $d1[0] * $trim, $vy + $d1[1] * $trim];
            $p1 = [$vx + $d2[0] * $trim, $vy + $d2[1] * $trim];

            $a0 = atan2($p0[1] - $cy, $p0[0] - $cx);
            $a1 = atan2($p1[1] - $cy, $p1[0] - $cx);
            $sweep = $a1 - $a0;
            while ($sweep > M_PI) {
                $sweep -= 2 * M_PI;
            }
            while ($sweep < -M_PI) {
                $sweep += 2 * M_PI;
            }

            $arcs[] = [
                'p0' => $p0,
                'p1' => $p1,
                'tag' => self::arcBeziers($cx, $cy, $radius, $a0, $sweep),
            ];
        }

        // Each vertex contributes an entry point, an optional arc, and an exit
        // point. A filleted vertex enters at p0 and leaves at p1; a sharp one
        // enters and leaves at the vertex itself.
        $nodes = [];
        foreach ($arcs as $i => $arc) {
            $nodes[] = $arc === null
                ? ['entry' => $points[$i], 'exit' => $points[$i], 'arc' => []]
                : ['entry' => $arc['p0'], 'exit' => $arc['p1'], 'arc' => $arc['tag']];
        }

        $ops = [['m', $nodes[0]['entry']]];
        foreach ($nodes as $i => $node) {
            foreach ($node['arc'] as $bezier) {
                $ops[] = ['c', $bezier];
            }
            $next = $nodes[($i + 1) % $n]['entry'];
            if (abs($next[0] - $node['exit'][0]) > 1e-9 || abs($next[1] - $node['exit'][1]) > 1e-9) {
                $ops[] = ['l', $next];
            }
        }
        $ops[] = ['z', []];

        return $ops;
    }

    /**
     * Cubic Beziers approximating an arc, as flat [c1x, c1y, c2x, c2y, x, y] lists.
     *
     * @return list<list<float>>
     */
    private static function arcBeziers(float $cx, float $cy, float $radius, float $start, float $sweep): array
    {
        $segments = max(1, (int) ceil(abs($sweep) / (M_PI / 2)));
        $step = $sweep / $segments;
        $k = (4 / 3) * tan($step / 4) * $radius;

        $out = [];
        $angle = $start;
        for ($i = 0; $i < $segments; $i++) {
            $next = $angle + $step;
            $p0 = [$cx + $radius * cos($angle), $cy + $radius * sin($angle)];
            $p1 = [$cx + $radius * cos($next), $cy + $radius * sin($next)];
            $t0 = [-sin($angle), cos($angle)];
            $t1 = [-sin($next), cos($next)];

            $out[] = [
                $p0[0] + $k * $t0[0], $p0[1] + $k * $t0[1],
                $p1[0] - $k * $t1[0], $p1[1] - $k * $t1[1],
                $p1[0], $p1[1],
            ];
            $angle = $next;
        }

        return $out;
    }

    /**
     * A rounded rectangle with independent corner radii: top-left, top-right,
     * bottom-right, bottom-left.
     *
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function rect(float $w, float $h, float|array $radii = 0.0): array
    {
        $r = is_array($radii) ? array_values($radii) : array_fill(0, 4, $radii);

        return self::roundedPolygon(
            [[0.0, 0.0], [$w, 0.0], [$w, $h], [0.0, $h]],
            [$r[0], $r[1], $r[2], $r[3]],
        );
    }

    /**
     * The SERAP signature container: a rectangle whose left edge steps out at a
     * given level, with a convex fillet where the step starts and an inverted
     * (reflex) fillet where it ends — rounded outside, cut in inside.
     *
     * @param  float  $w  shape width (inches)
     * @param  float  $h  shape height (inches)
     * @param  float  $upperInset  how far the upper (narrower) block is inset from the left
     * @param  float  $stepAt  y where the wide lower block begins
     * @param  float  $radius  fillet radius
     * @param  array{0: float, 1: float, 2: float, 3: float}  $outer  radii of the four real corners (TL, TR, BR, BL)
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function steppedLeftEdge(
        float $w,
        float $h,
        float $upperInset,
        float $stepAt,
        float $radius,
        array $outer = [0.0, 0.0, 0.0, 0.0],
    ): array {
        $upperInset = max(0.0, min($upperInset, $w - 0.4));
        $stepAt = max($radius * 2, min($stepAt, $h - $radius * 2));

        return self::roundedPolygon(
            [
                [$upperInset, 0.0],
                [$w, 0.0],
                [$w, $h],
                [0.0, $h],
                [0.0, $stepAt],
                [$upperInset, $stepAt],
            ],
            [$outer[0], $outer[1], $outer[2], $outer[3], $radius, $radius],
        );
    }

    /**
     * Mirror of steppedLeftEdge for a block that hugs the right edge.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $outer
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function steppedRightEdge(
        float $w,
        float $h,
        float $upperInset,
        float $stepAt,
        float $radius,
        array $outer = [0.0, 0.0, 0.0, 0.0],
    ): array {
        $upperInset = max(0.0, min($upperInset, $w - 0.4));
        $stepAt = max($radius * 2, min($stepAt, $h - $radius * 2));

        return self::roundedPolygon(
            [
                [0.0, 0.0],
                [$w - $upperInset, 0.0],
                [$w - $upperInset, $stepAt],
                [$w, $stepAt],
                [$w, $h],
                [0.0, $h],
            ],
            [$outer[0], $radius, $radius, $outer[1], $outer[2], $outer[3]],
        );
    }

    /**
     * A capsule / pill: fully rounded rectangle.
     *
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function pill(float $w, float $h): array
    {
        $r = min($w, $h) / 2;

        return self::rect($w, $h, $r);
    }

    /**
     * Closed block whose left edge follows a run of smooth curves.
     *
     * The stepped mask reads as a cut-out box; the cover needs an organic edge
     * that sweeps, so the outline is a Catmull-Rom spline through the anchors
     * instead of a rounded polygon. Anchors run top → bottom.
     *
     * @param  list<array{0: float, 1: float}>  $anchors
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function curveLeftEdge(float $w, float $h, array $anchors): array
    {
        return [...self::spline($anchors), ['l', [$w, $h]], ['l', [$w, 0.0]], ['z', []]];
    }

    /**
     * Closed band whose top edge follows a run of smooth curves. Anchors run
     * left → right; the shape fills down to the bottom-right corner.
     *
     * @param  list<array{0: float, 1: float}>  $anchors
     * @return list<array{0: string, 1: list<float>}>
     */
    public static function curveTopEdge(float $w, float $h, array $anchors): array
    {
        return [...self::spline($anchors), ['l', [$w, $h]], ['l', [0.0, $h]], ['z', []]];
    }

    /**
     * Catmull-Rom spline through the anchors, emitted as cubic Beziers.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: string, 1: list<float>}>
     */
    private static function spline(array $points): array
    {
        $n = count($points);
        if ($n < 2) {
            return $n === 1 ? [['m', $points[0]]] : [];
        }

        $ops = [['m', $points[0]]];
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $points[max($i - 1, 0)];
            $p1 = $points[$i];
            $p2 = $points[$i + 1];
            $p3 = $points[min($i + 2, $n - 1)];

            $ops[] = ['c', [
                $p1[0] + ($p2[0] - $p0[0]) / 6, $p1[1] + ($p2[1] - $p0[1]) / 6,
                $p2[0] - ($p3[0] - $p1[0]) / 6, $p2[1] - ($p3[1] - $p1[1]) / 6,
                $p2[0], $p2[1],
            ]];
        }

        return $ops;
    }
}
