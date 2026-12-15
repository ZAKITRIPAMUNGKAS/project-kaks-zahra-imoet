<?php

namespace App\Support\Presentation;

use Illuminate\Support\Carbon;
use ZipArchive;

/**
 * PowerPoint writer with native shapes, embedded images, native charts and
 * tables on a blank 16:9 canvas.
 *
 * Coordinates are inches, font sizes points, colours hex RGB without '#'.
 * Everything written stays editable in PowerPoint: no slide is rasterised.
 */
final class Deck
{
    private const EMU_PER_INCH = 914400;

    private const SLIDE_W = 13.333;

    private const SLIDE_H = 7.5;

    private const BLANK_LAYOUT = 'slideLayout7.xml';

    /** Longest edge of embedded photos; larger sources are downsampled. */
    private const MAX_IMAGE_PX = 2000;

    private const IMAGE_TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
    ];

    /** @var list<string> */
    private array $slides = [];

    /** @var list<string> */
    private array $shapes = [];

    /** @var array<string, array{name: string, data: string, ext: string}> */
    private array $media = [];

    /** @var list<string> */
    private array $charts = [];

    /** @var list<string> */
    private array $embeddings = [];

    private string $background = Palette::WHITE;

    private int $shapeId = 2;

    private int $mediaId = 0;

    private int $chartId = 0;

    private int $embedId = 0;

    public function __construct(private readonly string $templatePath) {}

    public function slide(string $background = Palette::WHITE): self
    {
        $this->flush();
        $this->background = $background;
        // Shape ids stay unique across the whole deck instead of restarting per slide.
        // iOS Quick Look caches drawn shapes by id, so a repeated id made it paint a
        // shape from an earlier slide (e.g. the trend hero card) over a later one.

        return $this;
    }

    /**
     * A shape drawn from explicit vector geometry (see Geometry).
     *
     * @param  list<array{0: string, 1: list<float>}>  $ops
     * @param  array{line?: ?string, lineWidth?: float, fill?: ?string, alpha?: float, shadow?: bool}  $options
     */
    public function shape(float $x, float $y, float $w, float $h, array $ops, array $options = []): self
    {
        if ($ops === []) {
            return $this;
        }

        $this->shapes[] = '<p:sp>'.$this->nvSpPr('Shape')
            .'<p:spPr>'.$this->xfrm($x, $y, $w, $h)
            .$this->pathGeometry($ops, $w, $h)
            .$this->fill($options['fill'] ?? null, $options['alpha'] ?? null)
            .$this->line($options['line'] ?? null, $options['lineWidth'] ?? 1.0)
            .'</p:spPr></p:sp>';

        return $this;
    }

    /**
     * @param  array{radius?: float|array<int, float>, line?: ?string, lineWidth?: float, fill?: ?string}  $options
     */
    public function rect(float $x, float $y, float $w, float $h, ?string $fill, array $options = []): self
    {
        $radius = $options['radius'] ?? 0.0;
        if (is_array($radius)) {
            return $this->shape($x, $y, $w, $h, Geometry::rect($w, $h, $radius), [
                'fill' => $fill,
                'line' => $options['line'] ?? null,
                'lineWidth' => $options['lineWidth'] ?? 1.0,
            ]);
        }

        if ($radius <= 0.0) {
            $geom = '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>';
        } elseif ($radius >= min($w, $h) / 2 - 1e-4 && abs($w - $h) < 1e-4) {
            $geom = '<a:prstGeom prst="ellipse"><a:avLst/></a:prstGeom>';
        } else {
            $adj = (int) round(min(50000, $radius / max(min($w, $h), 1e-6) * 100000));
            $geom = '<a:prstGeom prst="roundRect"><a:avLst><a:gd name="adj" fmla="val '.$adj.'"/></a:avLst></a:prstGeom>';
        }

        $this->shapes[] = '<p:sp>'.$this->nvSpPr('Shape')
            .'<p:spPr>'.$this->xfrm($x, $y, $w, $h)
            .$geom
            .$this->fill($fill)
            .$this->line($options['line'] ?? null, $options['lineWidth'] ?? 1.0)
            .'</p:spPr></p:sp>';

        return $this;
    }

    /**
     * Text box. $paragraphs is one paragraph (string / run list) or a list of
     * paragraphs; each paragraph is a string or a list of runs
     * [text, overrides].
     *
     * @param  string|list<mixed>  $paragraphs
     * @param  array<string, mixed>  $style
     */
    public function text(float $x, float $y, float $w, float $h, string|array $paragraphs, array $style = []): self
    {
        $inset = $this->emu($style['inset'] ?? 0);

        $wrap = ($style['wrap'] ?? true) ? 'square' : 'none';
        $body = '<p:txBody><a:bodyPr wrap="'.$wrap.'" lIns="'.$inset.'" tIns="'.$inset.'" rIns="'.$inset.'" bIns="'.$inset.'"'
            .' anchor="'.($style['anchor'] ?? 't').'" rtlCol="0"><a:noAutofit/></a:bodyPr><a:lstStyle/>'
            .$this->paragraphs($paragraphs, $style).'</p:txBody>';

        $this->shapes[] = '<p:sp>'.$this->nvSpPr('Text', true)
            .'<p:spPr>'.$this->xfrm($x, $y, $w, $h)
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'.$this->fill($style['fill'] ?? null).'<a:ln><a:noFill/></a:ln></p:spPr>'
            .$body.'</p:sp>';

        return $this;
    }

    /**
     * Embed a picture, cropped to fill the given box without distortion.
     *
     * @param  array{radius?: float|array<int, float>, geometry?: list<array{0: string, 1: list<float>}>, focusX?: float, focusY?: float, opacity?: float, grayscale?: bool}  $options
     */
    public function picture(float $x, float $y, float $w, float $h, string $path, array $options = []): self
    {
        if (! is_file($path)) {
            return $this;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! isset(self::IMAGE_TYPES[$ext])) {
            throw new \RuntimeException('Format gambar presentasi tidak didukung: '.$ext);
        }

        // Crop on the server instead of through <a:srcRect>: iOS Quick Look and
        // Keynote mis-place cropped pictures with a rounded preset geometry and
        // paint a dark placeholder box over the slide text.
        [$raw, $ext] = $this->fitted($path, $ext, $w / max($h, 1e-6), $options['focusX'] ?? 0.5, $options['focusY'] ?? 0.5);

        $key = md5($raw);
        if (! isset($this->media[$key])) {
            $this->media[$key] = ['name' => 'image'.(count($this->media) + 1).'.'.$ext, 'data' => $raw, 'ext' => $ext];
        }
        $relId = 'rIdImg'.$key;
        if (! in_array($key, $this->currentMedia, true)) {
            $this->currentMedia[] = $key;
        }

        $effects = '<a:alphaModFix amt="'.(int) round(max(0.0, min(1.0, $options['opacity'] ?? 1.0)) * 100000).'"/>'
            .(! empty($options['grayscale']) ? '<a:grayscl/>' : '');

        // Preset roundRect renders in every viewer (PowerPoint, Keynote, iOS preview);
        // custom geometry on pictures is ignored by some, leaving square corners.
        $geom = isset($options['radius']) && $options['radius'] > 0
            ? '<a:prstGeom prst="roundRect"><a:avLst><a:gd name="adj" fmla="val '
                .(int) round(min(50000, $options['radius'] / max(min($w, $h), 1e-6) * 100000)).'"/></a:avLst></a:prstGeom>'
            : (isset($options['geometry'])
                ? $this->pathGeometry($options['geometry'], $w, $h)
                : '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>');

        $id = $this->shapeId++;
        $this->shapes[] = '<p:pic><p:nvPicPr><p:cNvPr id="'.$id.'" name="Picture '.$id.'" descr="Foto BNI"/>'
            .'<p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
            .'<p:blipFill><a:blip r:embed="'.$relId.'">'.$effects.'</a:blip>'
            .'<a:stretch><a:fillRect/></a:stretch></p:blipFill>'
            .'<p:spPr>'.$this->xfrm($x, $y, $w, $h).$geom.'<a:ln><a:noFill/></a:ln></p:spPr></p:pic>';

        return $this;
    }

    /**
     * Native, editable trend chart on a real date axis.
     *
     * A scatter series over Excel day numbers keeps the horizontal spacing proportional
     * to the actual interval between balance dates — a category axis would space
     * unevenly sampled dates equally and misrepresent the trend.
     *
     * @param  list<array{at: Carbon, value: float, label: string}>  $points
     * @param  array{x: float, y: float, w: float, h: float}  $box
     * A single point is drawn only when `from`/`to` give the date axis a real span, so a
     * report with one balance date still shows the chart panel instead of a blank half.
     *
     * @param  array{color?: string, weight?: float, min?: float, max?: float, step?: float, numberFormat?: string, dateFormat?: string, emphasisLast?: bool, from?: Carbon, to?: Carbon}  $options
     */
    public function trendChart(array $points, array $box, array $options = []): self
    {
        $points = array_values($points);
        $hasSpan = isset($options['from'], $options['to']) && $options['from']->lt($options['to']);
        if (count($points) === 0 || (count($points) < 2 && ! $hasSpan)) {
            return $this;
        }

        $color = $options['color'] ?? Palette::TEAL;
        $chartId = ++$this->chartId;
        $dateFormat = $options['dateFormat'] ?? 'd/m';

        // Whole days since the Excel epoch. Both ends are pinned to midnight:
        // letting the current clock time leak in shifted every tick label by a
        // fraction of a day, so the axis printed the day before the first point.
        $epoch = Carbon::createFromDate(1899, 12, 30)->startOfDay();
        $serial = static fn (Carbon $date): int => (int) round(
            $epoch->diffInDays($date->copy()->startOfDay(), false)
        );

        $xXml = '';
        $yXml = '';
        $emph = '';
        $lastIndex = count($points) - 1;
        foreach (array_values($points) as $i => $point) {
            $xXml .= '<c:pt idx="'.$i.'"><c:v>'.$serial($point['at']).'</c:v></c:pt>';
            $yXml .= '<c:pt idx="'.$i.'"><c:v>'.number_format((float) $point['value'], 2, '.', '').'</c:v></c:pt>';
            if (! empty($options['emphasisLast']) && $i === $lastIndex) {
                $emph = '<c:dPt><c:idx val="'.$i.'"/>'
                    .'<c:marker><c:symbol val="circle"/><c:size val="9"/><c:spPr>'
                    .'<a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill>'
                    .'<a:ln w="19050"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:marker>'
                    .'<c:spPr><a:ln w="'.(int) round(($options['weight'] ?? 2.75) * 12700).'">'
                    .'<a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill></a:ln></c:spPr></c:dPt>';
            }
        }

        $endpointLabels = '<c:dLbl><c:idx val="'.$lastIndex.'"/><c:dLblPos val="t"/>'
            .'<c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/></c:dLbl>';
        $firstDay = $serial($points[0]['at']);
        $lastDay = $serial($points[$lastIndex]['at']);
        if ($hasSpan) {
            $firstDay = min($firstDay, $serial($options['from']));
            $lastDay = max($lastDay, $serial($options['to']));
        }
        $scaling = '<c:scaling><c:orientation val="minMax"/>'
            .(isset($options['max']) ? '<c:max val="'.number_format((float) $options['max'], 2, '.', '').'"/>' : '')
            .(isset($options['min']) ? '<c:min val="'.number_format((float) $options['min'], 2, '.', '').'"/>' : '')
            .'</c:scaling>';

        $chartXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<c:lang val="id-ID"/><c:roundedCorners val="0"/><c:chart><c:autoTitleDeleted val="1"/>'
            .'<c:plotArea><c:layout><c:manualLayout><c:layoutTarget val="inner"/>'
            .'<c:xMode val="edge"/><c:yMode val="edge"/><c:wMode val="factor"/><c:hMode val="factor"/>'
            .'<c:x val="0.10"/><c:y val="0.10"/><c:w val="0.81"/><c:h val="0.75"/>'
            .'</c:manualLayout></c:layout>'
            .'<c:scatterChart><c:scatterStyle val="smoothMarker"/><c:varyColors val="0"/>'
            .'<c:ser><c:idx val="0"/><c:order val="0"/>'
            .'<c:tx><c:strRef><c:f>Sheet1!$B$1</c:f><c:strCache><c:ptCount val="1"/><c:pt idx="0"><c:v>Saldo</c:v></c:pt></c:strCache></c:strRef></c:tx>'
            .'<c:spPr><a:ln w="'.(int) round(($options['weight'] ?? 2.75) * 12700).'" cap="rnd">'
            .'<a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:round/></a:ln></c:spPr>'
            .'<c:marker><c:symbol val="circle"/><c:size val="6"/><c:spPr>'
            .'<a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill>'
            .'<a:ln w="12700"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:marker>'
            .$emph
            .'<c:dLbls>'.$endpointLabels.'<c:numFmt formatCode="'.$this->escape($options['numberFormat'] ?? '#,##0').'" sourceLinked="0"/>'
            .$this->axisText().'<c:showLegendKey val="0"/><c:showVal val="0"/><c:showCatName val="0"/><c:showSerName val="0"/></c:dLbls>'
            .'<c:xVal><c:numRef><c:f>Sheet1!$A$2:$A$'.(count($points) + 1).'</c:f><c:numCache><c:formatCode>0</c:formatCode><c:ptCount val="'.count($points).'"/>'.$xXml.'</c:numCache></c:numRef></c:xVal>'
            .'<c:yVal><c:numRef><c:f>Sheet1!$B$2:$B$'.(count($points) + 1).'</c:f><c:numCache><c:formatCode>#,##0</c:formatCode><c:ptCount val="'.count($points).'"/>'.$yXml.'</c:numCache></c:numRef></c:yVal>'
            .'<c:smooth val="'.(($options['smooth'] ?? true) && count($points) > 2 ? '1' : '0').'"/></c:ser>'
            .'<c:axId val="'.$chartId.'1"/><c:axId val="'.$chartId.'2"/></c:scatterChart>'
            .'<c:valAx><c:axId val="'.$chartId.'2"/>'.$scaling.'<c:delete val="0"/><c:axPos val="l"/>'
            .'<c:majorGridlines><c:spPr><a:ln w="6350"><a:solidFill><a:srgbClr val="'.Palette::BORDER.'"/></a:solidFill></a:ln></c:spPr></c:majorGridlines>'
            .'<c:numFmt formatCode="'.$this->escape($options['numberFormat'] ?? '#,##0').'" sourceLinked="0"/>'
            .'<c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            .(isset($options['axisTitle'])
                ? '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="800" b="0">'
                    .'<a:solidFill><a:srgbClr val="'.Palette::MUTED.'"/></a:solidFill></a:defRPr></a:pPr>'
                    .'<a:r><a:rPr lang="id-ID" sz="800"/><a:t>'.$this->escape($options['axisTitle']).'</a:t></a:r>'
                    .'</a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
                : '')
            .'<c:spPr><a:ln><a:noFill/></a:ln></c:spPr>'
            .$this->axisText()
            .'<c:crossAx val="'.$chartId.'1"/><c:crosses val="min"/><c:crossBetween val="midCat"/>'
            .(isset($options['step']) ? '<c:majorUnit val="'.number_format((float) $options['step'], 2, '.', '').'"/>' : '')
            .'</c:valAx>'
            .'<c:valAx><c:axId val="'.$chartId.'1"/><c:scaling><c:orientation val="minMax"/>'
            .'<c:max val="'.$lastDay.'"/><c:min val="'.$firstDay.'"/>'
            .'</c:scaling><c:delete val="0"/><c:axPos val="b"/>'
            .'<c:numFmt formatCode="'.$this->escape($dateFormat).'" sourceLinked="0"/>'
            .'<c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="low"/>'
            .'<c:spPr><a:ln w="6350"><a:solidFill><a:srgbClr val="'.Palette::BORDER.'"/></a:solidFill></a:ln></c:spPr>'
            .$this->axisText()
            .'<c:crossAx val="'.$chartId.'2"/><c:crosses val="min"/>'
            .(isset($options['unit']) ? '<c:majorUnit val="'.(int) $options['unit'].'"/>' : '')
            .'</c:valAx>'
            .'</c:plotArea><c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart></c:chartSpace>';

        $this->charts[] = $chartXml;
        $this->currentCharts[] = count($this->charts) - 1;
        $this->embeddings[] = $this->chartWorkbook(
            array_map(static fn (array $p): string => $p['label'], $points),
            array_map(static fn (array $p): float => (float) $p['value'], $points),
            array_map(fn (array $p): int => $serial($p['at']), $points),
        );

        $this->chartFrame($chartId, $box);

        return $this;
    }

    /**
     * Trend line drawn from plain shapes (gridlines, axis labels, one open path,
     * point markers) instead of a native chart part.
     *
     * Apple Quick Look mis-renders slides around native charts and paints shapes
     * from the chart slide onto later slides; plain shapes render the same in
     * every viewer and stay editable. The horizontal axis is a real date scale.
     *
     * @param  list<array{at: Carbon, value: float, label: string}>  $points
     * @param  array{x: float, y: float, w: float, h: float}  $box
     * @param  array{color?: string, weight?: float, min: float, max: float, step: float, emphasisLast?: bool, smooth?: bool, from?: Carbon, to?: Carbon}  $options
     */
    public function lineChart(array $points, array $box, array $options): self
    {
        $points = array_values($points);
        if ($points === []) {
            return $this;
        }

        $color = $options['color'] ?? Palette::TEAL;
        $min = (float) $options['min'];
        $max = (float) $options['max'];
        $step = max((float) $options['step'], 1e-9);
        $range = max($max - $min, 1e-9);
        $decimals = $step < 1 ? 1 : 0;
        $format = static fn (float $v): string => number_format($v, $decimals, ',', '.');

        $from = $points[0]['at']->copy()->startOfDay();
        $to = $points[count($points) - 1]['at']->copy()->startOfDay();
        if (isset($options['from'])) {
            $from = $from->min($options['from']->copy()->startOfDay());
        }
        if (isset($options['to'])) {
            $to = $to->max($options['to']->copy()->startOfDay());
        }
        $span = max(1, (int) $from->diffInDays($to));

        $labelW = 0.55;
        $px = $box['x'] + $labelW + 0.08;
        $pw = $box['w'] - $labelW - 0.08 - 0.20;
        $py = $box['y'] + 0.25;
        $ph = $box['h'] - 0.25 - 0.40;
        $xAt = static fn (Carbon $d): float => $px + $pw * ((int) $from->diffInDays($d->copy()->startOfDay())) / $span;
        $yAt = static fn (float $v): float => $py + $ph * (1 - ($v - $min) / $range);
        $axis = Type::style(8.0, Palette::MUTED, false, ['wrap' => false]);

        for ($i = 0, $v = $min; $v <= $max + $step * 1e-6 && $i < 40; $i++, $v = $min + $i * $step) {
            $yy = $yAt($v);
            $this->rect($px, $yy - 0.004, $pw, 0.008, $i === 0 ? Palette::SOFT_TEAL : Palette::BORDER);
            $this->text($box['x'], $yy - 0.08, $labelW, 0.16, $format($v), $axis + ['align' => 'r']);
        }

        // Tick spacing follows the span so short ranges still get several dated
        // ticks (a fixed 7-day unit left a 6-day range with a single label).
        $unit = 30;
        foreach ([1, 2, 3, 7, 14, 30] as $candidate) {
            if ($span / $candidate <= 8) {
                $unit = $candidate;
                break;
            }
        }
        for ($day = 0; $day <= $span; $day += $unit) {
            $xx = $px + $pw * $day / $span;
            $this->text($xx - 0.40, $py + $ph + 0.10, 0.80, 0.16, Money::shortDate($from->copy()->addDays($day)), $axis + ['align' => 'ctr']);
        }

        $coords = array_map(static fn (array $p): array => [$xAt($p['at']) - $px, $yAt((float) $p['value']) - $py], $points);
        if (count($coords) > 1) {
            $ops = ($options['smooth'] ?? true) && count($coords) > 2
                ? Geometry::spline($coords)
                : [['m', $coords[0]], ...array_map(static fn (array $c): array => ['l', $c], array_slice($coords, 1))];
            $this->shape($px, $py, $pw, $ph, $ops, ['line' => $color, 'lineWidth' => $options['weight'] ?? 2.75]);
        }

        $last = count($points) - 1;
        foreach ($points as $i => $point) {
            $emphasis = ! empty($options['emphasisLast']) && $i === $last;
            $r = $emphasis ? 0.075 : 0.045;
            $cx = $coords[$i][0] + $px;
            $cy = $coords[$i][1] + $py;
            $this->rect($cx - $r, $cy - $r, $r * 2, $r * 2, $color, ['radius' => $r, 'line' => Palette::WHITE, 'lineWidth' => $emphasis ? 1.5 : 1.0]);
            if ($emphasis) {
                $this->text($cx - 1.10, $cy - 0.32, 1.22, 0.18, $format((float) $point['value']),
                    Type::style(9.0, Palette::INK, true, ['wrap' => false, 'align' => 'r']));
            }
        }

        return $this;
    }

    /**
     * Minimal chart text style shared by every axis.
     */
    private function axisText(): string
    {
        return '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1000" b="0">'
            .'<a:solidFill><a:srgbClr val="'.Palette::MUTED.'"/></a:solidFill>'
            .'<a:latin typeface="'.Type::FAMILY.'"/></a:defRPr></a:pPr></a:p></c:txPr>';
    }

    private function chartFrame(int $chartId, array $box): void
    {
        $id = $this->shapeId++;
        $this->shapes[] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="'.$id.'" name="Chart '.$chartId.'"/>'
            .'<p:cNvGraphicFramePr/><p:nvPr/></p:nvGraphicFramePr>'
            .'<p:xfrm><a:off x="'.$this->emu($box['x']).'" y="'.$this->emu($box['y']).'"/><a:ext cx="'.$this->emu($box['w']).'" cy="'.$this->emu($box['h']).'"/></p:xfrm>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
            .'<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="rIdChart'.$chartId.'"/>'
            .'</a:graphicData></a:graphic></p:graphicFrame>';
    }

    /**
     * Native, editable bar chart (horizontal ranking).
     *
     * @param  list<array{label: string, value: float}>  $bars
     * @param  array{x: float, y: float, w: float, h: float}  $box
     * @param  array{colors?: list<string>, numberFormat?: string}  $options
     */
    public function barChart(array $bars, array $box, array $options = []): self
    {
        if ($bars === []) {
            return $this;
        }

        $chartId = ++$this->chartId;
        $colors = $options['colors'] ?? [];

        $catXml = '';
        $valXml = '';
        $dptXml = '';
        $max = 1.0;
        foreach ($bars as $i => $bar) {
            $max = max($max, abs((float) $bar['value']));
        }
        foreach ($bars as $i => $bar) {
            $catXml .= '<c:pt idx="'.$i.'"><c:v>'.$this->escape($bar['label']).'</c:v></c:pt>';
            $valXml .= '<c:pt idx="'.$i.'"><c:v>'.number_format((float) $bar['value'], 2, '.', '').'</c:v></c:pt>';
            $color = $colors[$i] ?? Palette::BAR_NEUTRAL;
            $dptXml .= '<c:dPt><c:idx val="'.$i.'"/><c:bubble3D val="0"/><c:spPr><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:ln><a:noFill/></a:ln></c:spPr></c:dPt>';
        }

        $chartXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<c:roundedCorners val="0"/><c:chart><c:autoTitleDeleted val="1"/><c:plotArea><c:layout/>'
            .'<c:barChart><c:barDir val="bar"/><c:grouping val="clustered"/><c:varyColors val="1"/>'
            .'<c:ser><c:idx val="0"/><c:order val="0"/>'
            .'<c:spPr><a:solidFill><a:srgbClr val="'.Palette::BAR_NEUTRAL.'"/></a:solidFill><a:ln><a:noFill/></a:ln></c:spPr>'
            .$dptXml
            .'<c:invertIfNegative val="0"/>'
            .'<c:dLbls><c:numFmt formatCode="'.$this->escape($options['numberFormat'] ?? '#,##0').'" sourceLinked="0"/><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'
            .'<c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="0"/><c:showBubbleSize val="0"/></c:dLbls>'
            .'<c:cat><c:strRef><c:f>Sheet1!$A$2:$A$'.(count($bars) + 1).'</c:f><c:strCache><c:ptCount val="'.count($bars).'"/>'.$catXml.'</c:strCache></c:strRef></c:cat>'
            .'<c:val><c:numRef><c:f>Sheet1!$B$2:$B$'.(count($bars) + 1).'</c:f><c:numCache><c:formatCode>#,##0</c:formatCode><c:ptCount val="'.count($bars).'"/>'.$valXml.'</c:numCache></c:numRef></c:val>'
            .'</c:ser>'
            .'<c:gapWidth val="45"/><c:axId val="'.$chartId.'1"/><c:axId val="'.$chartId.'2"/></c:barChart>'
            .'<c:valAx><c:axId val="'.$chartId.'2"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/>'
            .'<c:majorGridlines><c:spPr><a:ln w="6350"><a:solidFill><a:srgbClr val="'.Palette::BORDER.'"/></a:solidFill></a:ln></c:spPr></c:majorGridlines>'
            .'<c:numFmt formatCode="'.$this->escape($options['numberFormat'] ?? '#,##0').'" sourceLinked="0"/>'
            .'<c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            .(isset($options['axisTitle'])
                ? '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="800" b="0">'
                    .'<a:solidFill><a:srgbClr val="'.Palette::MUTED.'"/></a:solidFill></a:defRPr></a:pPr>'
                    .'<a:r><a:rPr lang="id-ID" sz="800"/><a:t>'.$this->escape($options['axisTitle']).'</a:t></a:r>'
                    .'</a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
                : '')
            .'<c:spPr><a:ln><a:noFill/></a:ln></c:spPr>'
            .'<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="900" b="0"><a:solidFill><a:srgbClr val="'.Palette::MUTED.'"/></a:solidFill><a:latin typeface="'.Type::FAMILY.'"/></a:defRPr></a:pPr></a:p></c:txPr>'
            .'<c:crossAx val="'.$chartId.'1"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>'
            .'<c:catAx><c:axId val="'.$chartId.'1"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/>'
            .'<c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            .'<c:spPr><a:ln w="6350"><a:solidFill><a:srgbClr val="'.Palette::BORDER.'"/></a:solidFill></a:ln></c:spPr>'
            .'<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1000" b="0"><a:solidFill><a:srgbClr val="'.Palette::INK.'"/></a:solidFill><a:latin typeface="'.Type::FAMILY.'"/></a:defRPr></a:pPr></a:p></c:txPr>'
            .'<c:crossAx val="'.$chartId.'2"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="0"/><c:noMultiLvlLbl val="0"/></c:catAx>'
            .'</c:plotArea><c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart></c:chartSpace>';

        $this->charts[] = $chartXml;
        $this->currentCharts[] = count($this->charts) - 1;
        $this->embeddings[] = $this->chartWorkbook(array_map(static fn (array $b): string => $b['label'], $bars), array_map(static fn (array $b): float => (float) $b['value'], $bars));

        $this->chartFrame($chartId, $box);

        return $this;
    }

    /**
     * Native, editable doughnut chart for a proportional composition.
     *
     * @param  list<array{label: string, value: float}>  $slices
     * @param  array{x: float, y: float, w: float, h: float}  $box
     * @param  array{colors?: list<string>, hole?: int, labels?: bool}  $options
     */
    public function doughnutChart(array $slices, array $box, array $options = []): self
    {
        if ($slices === []) {
            return $this;
        }

        $chartId = ++$this->chartId;
        $colors = $options['colors'] ?? [];
        $hole = $options['hole'] ?? 62;

        $catXml = '';
        $valXml = '';
        $dptXml = '';
        foreach (array_values($slices) as $i => $slice) {
            $catXml .= '<c:pt idx="'.$i.'"><c:v>'.$this->escape($slice['label']).'</c:v></c:pt>';
            $valXml .= '<c:pt idx="'.$i.'"><c:v>'.rtrim(rtrim(number_format((float) $slice['value'], 2, '.', ''), '0'), '.').'</c:v></c:pt>';
            $color = $colors[$i] ?? Palette::SOFT_TEAL;
            $dptXml .= '<c:dPt><c:idx val="'.$i.'"/><c:bubble3D val="0"/><c:spPr><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill>'
                .'<a:ln w="19050"><a:solidFill><a:srgbClr val="'.Palette::WHITE.'"/></a:solidFill></a:ln></c:spPr></c:dPt>';
        }

        $labels = ! empty($options['labels'])
            ? '<c:showVal val="1"/>'
            : '<c:showVal val="0"/>';

        $chartXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<c:roundedCorners val="0"/><c:chart><c:autoTitleDeleted val="1"/><c:plotArea><c:layout/>'
            .'<c:doughnutChart><c:varyColors val="1"/>'
            .'<c:ser><c:idx val="0"/><c:order val="0"/>'
            .'<c:tx><c:strRef><c:f>Sheet1!$B$1</c:f><c:strCache><c:ptCount val="1"/><c:pt idx="0"><c:v>Saldo</c:v></c:pt></c:strCache></c:strRef></c:tx>'
            .$dptXml
            .'<c:dLbls><c:numFmt formatCode="#,##0" sourceLinked="0"/><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'
            .'<c:showLegendKey val="0"/>'.$labels.'<c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="0"/><c:showBubbleSize val="0"/>'
            .'<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="900" b="1"><a:solidFill><a:srgbClr val="'.Palette::WHITE.'"/></a:solidFill></a:defRPr></a:pPr></a:p></c:txPr>'
            .'</c:dLbls>'
            .'<c:cat><c:strRef><c:f>Sheet1!$A$2:$A$'.(count($slices) + 1).'</c:f><c:strCache><c:ptCount val="'.count($slices).'"/>'.$catXml.'</c:strCache></c:strRef></c:cat>'
            .'<c:val><c:numRef><c:f>Sheet1!$B$2:$B$'.(count($slices) + 1).'</c:f><c:numCache><c:formatCode>#,##0</c:formatCode><c:ptCount val="'.count($slices).'"/>'.$valXml.'</c:numCache></c:numRef></c:val>'
            .'</c:ser><c:firstSliceAng val="0"/><c:holeSize val="'.$hole.'"/></c:doughnutChart>'
            .'</c:plotArea><c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/><c:legend><c:legendPos val="r"/><c:overlay val="0"/>'
            .$this->legendText().'</c:legend></c:chart></c:chartSpace>';

        $this->charts[] = $chartXml;
        $this->currentCharts[] = count($this->charts) - 1;
        $this->embeddings[] = $this->chartWorkbook(
            array_map(static fn (array $s): string => $s['label'], $slices),
            array_map(static fn (array $s): float => (float) $s['value'], $slices),
        );

        $this->chartFrame($chartId, $box);

        return $this;
    }

    private function legendText(): string
    {
        return '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1000" b="0">'
            .'<a:solidFill><a:srgbClr val="'.Palette::INK.'"/></a:solidFill>'
            .'<a:latin typeface="'.Type::FAMILY.'"/></a:defRPr></a:pPr></a:p></c:txPr>';
    }

    /**
     * Native table with per-cell colour and alignment.
     *
     * @param  list<float>  $columnWidths  inches
     * @param  list<list<string>>  $rows  first row is the header when $style['header'] is set
     * @param  array<string, mixed>  $style
     */
    public function table(float $x, float $y, array $columnWidths, array $rows, array $style = []): self
    {
        $rowHeight = $style['rowHeight'] ?? 0.36;
        $size = $style['size'] ?? Type::TABLE;
        $sizes = $style['sizes'] ?? [];
        $grid = implode('', array_map(fn (float $w): string => '<a:gridCol w="'.$this->emu($w).'"/>', $columnWidths));

        $body = '';
        $header = $style['headerColor'] ?? null;
        $hasHeader = $header !== null || ! empty($style['header']);
        foreach ($rows as $r => $cells) {
            $isHeader = $hasHeader && $r === 0;
            $fill = $isHeader ? $header : ($style['fills'][$r] ?? null);
            $body .= '<a:tr h="'.$this->emu($sizes[$r] ?? $rowHeight).'">';
            foreach ($cells as $c => $value) {
                $color = $isHeader
                    ? ($style['headerText'] ?? Palette::WHITE)
                    : ($style['colors'][$r][$c] ?? Palette::INK);
                $cellSize = $isHeader ? ($style['headerSize'] ?? Type::SMALL) : $size;
                $bold = $isHeader || ! empty($style['bold'][$r][$c]);
                $fit = ! empty($style['fit']);
                if ($fit) {
                    $cellSize = Measure::fit($value, $columnWidths[$c] - 0.16, $cellSize, 0.85, $bold);
                }
                $run = $this->run((string) $value, [
                    'size' => $cellSize,
                    'bold' => $bold,
                    'color' => $color,
                    'font' => ! $isHeader && in_array($c, $style['numeric'] ?? [], true) ? Type::TABLE_NUMERALS : Type::FAMILY,
                    'tracking' => $isHeader ? Type::EYEBROW_TRACK : null,
                ]);
                $align = $style['align'][$c] ?? 'l';
                $topBorder = $style['borders'][$r] ?? null;
                $bottom = $style['bottoms'][$r] ?? $style['bottom'][$r] ?? null;

                $body .= '<a:tc><a:txBody><a:bodyPr'.($fit ? ' wrap="none"' : '').'/><a:lstStyle/><a:p><a:pPr algn="'.$align.'"/>'.$run.'</a:p></a:txBody>'
                    .'<a:tcPr marL="'.($style['padLeft'][$c] ?? 60960).'" marR="'.($style['padRight'][$c] ?? 60960).'" marT="0" marB="0" anchor="ctr">'
                    .'<a:lnL w="0"><a:noFill/></a:lnL><a:lnR w="0"><a:noFill/></a:lnR>'
                    .($topBorder === null ? '<a:lnT w="0"><a:noFill/></a:lnT>' : '<a:lnT w="'.(int) round(($topBorder['w'] ?? 1) * 12700).'"><a:solidFill><a:srgbClr val="'.$topBorder['color'].'"/></a:solidFill></a:lnT>')
                    .($bottom === null ? '<a:lnB w="0"><a:noFill/></a:lnB>' : '<a:lnB w="'.(int) round(($bottom['w'] ?? 1) * 12700).'"><a:solidFill><a:srgbClr val="'.$bottom['color'].'"/></a:solidFill></a:lnB>')
                    .($fill === null ? '<a:noFill/>' : '<a:solidFill><a:srgbClr val="'.$fill.'"/></a:solidFill>')
                    .'</a:tcPr></a:tc>';
            }
            $body .= '</a:tr>';
        }

        $id = $this->shapeId++;
        $height = 0.0;
        foreach ($rows as $r => $_) {
            $height += $sizes[$r] ?? $rowHeight;
        }

        $this->shapes[] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="'.$id.'" name="Table '.$id.'"/>'
            .'<p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr><p:nvPr/></p:nvGraphicFramePr>'
            .'<p:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu(array_sum($columnWidths)).'" cy="'.$this->emu($height).'"/></p:xfrm>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table">'
            .'<a:tbl><a:tblPr firstRow="'.($hasHeader ? 1 : 0).'" bandRow="0"/>'
            .'<a:tblGrid>'.$grid.'</a:tblGrid>'.$body.'</a:tbl></a:graphicData></a:graphic></p:graphicFrame>';

        return $this;
    }

    public function count(): int
    {
        return count($this->slides) + ($this->shapes === [] ? 0 : 1);
    }

    public function save(string $path, string $title, string $author = 'Serap'): void
    {
        $this->flush();
        if ($this->slides === []) {
            throw new \RuntimeException('Presentasi tidak memiliki slide.');
        }
        if (! copy($this->templatePath, $path)) {
            throw new \RuntimeException('Template presentasi tidak dapat disalin.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Berkas presentasi tidak dapat dibuka.');
        }

        $this->writeMedia($zip);

        $ids = '';
        $relationships = '';
        $overrides = '';

        foreach ($this->slides as $i => $xml) {
            $n = $i + 1;
            $zip->addFromString("ppt/slides/slide{$n}.xml", $xml);

            $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/'.self::BLANK_LAYOUT.'"/>';
            foreach ($this->slideMedia[$i] ?? [] as $key) {
                $rels .= '<Relationship Id="rIdImg'.$key.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/'.$this->media[$key]['name'].'"/>';
            }
            foreach ($this->slideCharts[$i] ?? [] as $chartIndex) {
                $relId = 'rIdChart'.($chartIndex + 1);
                $rels .= '<Relationship Id="'.$relId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart'.($chartIndex + 1).'.xml"/>';
            }
            $rels .= '</Relationships>';
            $zip->addFromString("ppt/slides/_rels/slide{$n}.xml.rels", $rels);

            $ids .= '<p:sldId id="'.(255 + $n).'" r:id="rIdSlide'.$n.'"/>';
            $relationships .= '<Relationship Id="rIdSlide'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$n.'.xml"/>';
            $overrides .= '<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }

        // No embedded fonts: the deck uses Arial, which every viewer ships. The old
        // embed carried Plus Jakarta Sans under the name "Arial", so viewers that
        // honour embedded fonts rendered different glyph widths than the layout used.
        $this->patch($zip, 'ppt/presentation.xml', [
            '</p:sldMasterIdLst>' => '</p:sldMasterIdLst><p:sldIdLst>'.$ids.'</p:sldIdLst>',
        ]);
        $this->patch($zip, 'ppt/_rels/presentation.xml.rels', ['</Relationships>' => $relationships.'</Relationships>']);

        $extraOverrides = $overrides;
        foreach (array_keys($this->charts) as $index) {
            $extraOverrides .= '<Override PartName="/ppt/charts/chart'.($index + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
            $extraOverrides .= '<Override PartName="/ppt/embeddings/Microsoft_Excel_Sheet'.($index + 1).'.xlsx" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"/>';
        }
        $types = (string) $zip->getFromName('[Content_Types].xml');
        $typeDocument = simplexml_load_string($types);
        $defaults = '';
        $existingExtensions = [];
        foreach ($typeDocument->Default as $default) {
            $existingExtensions[] = strtolower((string) $default['Extension']);
        }
        foreach (array_unique(array_column($this->media, 'ext')) as $extension) {
            if (! in_array($extension, $existingExtensions, true)) {
                $defaults .= '<Default Extension="'.$extension.'" ContentType="'.self::IMAGE_TYPES[$extension].'"/>';
            }
        }
        $this->patch($zip, '[Content_Types].xml', ['</Types>' => $defaults.$extraOverrides.'</Types>']);

        $core = (string) $zip->getFromName('docProps/core.xml');
        $core = preg_replace('#<dc:title>.*?</dc:title>#s', '<dc:title>'.$this->escape($title).'</dc:title>', $core) ?? $core;
        $core = preg_replace('#<dc:creator>.*?</dc:creator>#s', '<dc:creator>'.$this->escape($author).'</dc:creator>', $core) ?? $core;
        $zip->addFromString('docProps/core.xml', $core);

        if (! $zip->close()) {
            throw new \RuntimeException('Berkas presentasi gagal disimpan.');
        }
    }

    /** @var array<int, list<string>> */
    private array $slideMedia = [];

    /** @var array<int, list<int>> */
    private array $slideCharts = [];

    /** @var list<string> */
    private array $currentMedia = [];

    /** @var list<int> */
    private array $currentCharts = [];

    private function writeMedia(ZipArchive $zip): void
    {
        foreach ($this->media as $key => $asset) {
            $zip->addFromString('ppt/media/'.$asset['name'], $asset['data']);
        }
        foreach ($this->charts as $index => $xml) {
            $zip->addFromString('ppt/charts/chart'.($index + 1).'.xml', str_replace(
                '</c:chartSpace>',
                '<c:externalData r:id="rId1"><c:autoUpdate val="0"/></c:externalData></c:chartSpace>',
                $xml,
            ));
            $zip->addFromString('ppt/charts/_rels/chart'.($index + 1).'.xml.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/package" Target="../embeddings/Microsoft_Excel_Sheet'.($index + 1).'.xlsx"/>'
                .'</Relationships>');
            $zip->addFromString('ppt/embeddings/Microsoft_Excel_Sheet'.($index + 1).'.xlsx', $this->embeddings[$index] ?? $this->emptyWorkbook());
        }
    }

    private function flush(): void
    {
        if ($this->shapes === []) {
            return;
        }

        $this->slides[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="'.$this->background.'"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'
            .'<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .implode('', $this->shapes)
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';

        $this->slideMedia[count($this->slides) - 1] = $this->currentMedia;
        $this->slideCharts[count($this->slides) - 1] = $this->currentCharts;
        $this->shapes = [];
        $this->currentMedia = [];
        $this->currentCharts = [];
    }

    /** @param array<string, string> $replacements */
    private function patch(ZipArchive $zip, string $name, array $replacements): void
    {
        $xml = (string) $zip->getFromName($name);
        foreach ($replacements as $search => $replace) {
            if (substr_count($xml, $search) !== 1) {
                throw new \RuntimeException("Template presentasi tidak valid ({$name}).");
            }
            $xml = str_replace($search, $replace, $xml);
        }
        $zip->addFromString($name, $xml);
    }

    /**
     * @param  string|list<mixed>  $paragraphs
     * @param  array<string, mixed>  $style
     */
    private function paragraphs(string|array $paragraphs, array $style): string
    {
        $xml = '';
        $first = true;
        $line = match (true) {
            isset($style['linePoints']) => '<a:lnSpc><a:spcPts val="'.(int) round($style['linePoints'] * 100).'"/></a:lnSpc>',
            isset($style['lineSpacing']) => '<a:lnSpc><a:spcPct val="'.(int) round($style['lineSpacing'] * 1000).'"/></a:lnSpc>',
            default => '',
        };
        $after = isset($style['spacingAfter']) ? '<a:spcAft><a:spcPts val="'.(int) round($style['spacingAfter'] * 100).'"/></a:spcAft>' : '';

        foreach (is_string($paragraphs) ? [$paragraphs] : $paragraphs as $paragraph) {
            $runs = match (true) {
                is_string($paragraph) => [[$paragraph, []]],
                // a single run given as [text, style] rather than a run list
                isset($paragraph[0]) && is_string($paragraph[0]) => [$paragraph],
                default => $paragraph,
            };
            $before = $first && isset($style['spacing'])
                ? '<a:spcBef><a:spcPts val="'.(int) round($style['spacing'] * 100).'"/></a:spcBef>'
                : '';
            $xml .= '<a:p><a:pPr algn="'.($style['align'] ?? 'l').'">'.$line.$before.$after.'</a:pPr>';
            foreach ($runs as $run) {
                $xml .= $this->run($run[0], ($run[1] ?? []) + $style);
            }
            $xml .= '<a:endParaRPr lang="id-ID" sz="'.(int) round(($style['size'] ?? Type::BODY) * 100).'" dirty="0"/></a:p>';
            $first = false;
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private function run(string $text, array $style): string
    {
        $tracking = isset($style['tracking']) ? ' spc="'.$style['tracking'].'"' : '';

        return '<a:r><a:rPr lang="id-ID" sz="'.(int) round(($style['size'] ?? Type::BODY) * 100).'"'
            .' b="'.(! empty($style['bold']) ? '1' : '0').'"'.$tracking.' dirty="0">'
            .'<a:solidFill><a:srgbClr val="'.($style['color'] ?? Palette::INK).'"/></a:solidFill>'
            .'<a:latin typeface="'.$this->escape($style['font'] ?? Type::FAMILY).'"/>'
            .'<a:cs typeface="'.$this->escape($style['font'] ?? Type::FAMILY).'"/>'
            .'</a:rPr><a:t>'.$this->escape($text).'</a:t></a:r>';
    }

    /**
     * Native custom geometry from path operations.
     *
     * @param  list<array{0: string, 1: list<float>}>  $ops
     */
    private function pathGeometry(array $ops, float $w, float $h): string
    {
        $cx = $this->emu(max($w, 0.01));
        $cy = $this->emu(max($h, 0.01));
        $path = '';
        foreach ($ops as [$op, $args]) {
            $points = '';
            for ($i = 0; $i + 1 < count($args); $i += 2) {
                $points .= '<a:pt x="'.$this->emu($args[$i]).'" y="'.$this->emu($args[$i + 1]).'"/>';
            }
            $path .= match ($op) {
                'm' => '<a:moveTo>'.$points.'</a:moveTo>',
                'l' => '<a:lnTo>'.$points.'</a:lnTo>',
                'c' => '<a:cubicBezTo>'.$points.'</a:cubicBezTo>',
                'z' => '<a:close/>',
                default => '',
            };
        }

        return '<a:custGeom><a:avLst/><a:gdLst/><a:ahLst/><a:cxnLst/><a:rect l="0" t="0" r="r" b="b"/>'
            .'<a:pathLst><a:path w="'.$cx.'" h="'.$cy.'">'.$path.'</a:path></a:pathLst></a:custGeom>';
    }

    /**
     * Image bytes already cropped to the box ratio (and capped in size), so the
     * picture needs no <a:srcRect>. Images that already match are passed through.
     *
     * @return array{0: string, 1: string} bytes, extension
     */
    private function fitted(string $path, string $ext, float $boxRatio, float $focusX, float $focusY): array
    {
        $raw = (string) file_get_contents($path);
        [$cl, $ct, $cr, $cb] = $this->crop($path, $boxRatio, $focusX, $focusY);
        $size = @getimagesize($path);
        $trivial = max($cl, $ct, $cr, $cb) < 0.002;
        if ($size === false || ($trivial && $size[0] <= self::MAX_IMAGE_PX) || ! function_exists('imagecreatefromstring')) {
            return [$raw, $ext];
        }

        $source = @imagecreatefromstring($raw);
        if ($source === false) {
            return [$raw, $ext];
        }

        [$iw, $ih] = $size;
        $sx = (int) round($cl * $iw);
        $sy = (int) round($ct * $ih);
        $sw = max(1, (int) round((1 - $cl - $cr) * $iw));
        $sh = max(1, (int) round((1 - $ct - $cb) * $ih));
        $scale = min(1.0, self::MAX_IMAGE_PX / max($sw, $sh));
        $dw = max(1, (int) round($sw * $scale));
        $dh = max(1, (int) round($sh * $scale));

        $target = imagecreatetruecolor($dw, $dh);
        $png = $ext === 'png';
        if ($png) {
            imagealphablending($target, false);
            imagesavealpha($target, true);
        }
        imagecopyresampled($target, $source, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);

        ob_start();
        $png ? imagepng($target, null, 6) : imagejpeg($target, null, 88);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);
        imagedestroy($source);

        return [$bytes, $png ? 'png' : 'jpg'];
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float} crop fractions l,t,r,b
     */
    private function crop(string $path, float $boxRatio, float $focusX, float $focusY): array
    {
        $size = @getimagesize($path);
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return [0.0, 0.0, 0.0, 0.0];
        }

        $imageRatio = $size[0] / $size[1];
        if ($imageRatio > $boxRatio) {
            $keep = $boxRatio / $imageRatio;
            $excess = 1 - $keep;
            $left = $excess * $focusX;

            return [$left, 0.0, $excess - $left, 0.0];
        }

        $keep = $imageRatio / $boxRatio;
        $excess = 1 - $keep;
        $top = $excess * $focusY;

        return [0.0, $top, 0.0, $excess - $top];
    }

    /**
     * Minimal xlsx backing the chart data, so values stay editable in PowerPoint.
     *
     * @param  list<string>  $categories
     * @param  list<float>  $values
     * @param  list<float>|null  $serials  Excel date serials for date-axis charts
     */
    private function chartWorkbook(array $categories, array $values, ?array $serials = null): string
    {
        $rows = '<row r="1"><c r="A1" t="inlineStr"><is><t>Tanggal</t></is></c><c r="B1" t="inlineStr"><is><t>Saldo</t></is></c></row>';
        foreach ($categories as $i => $label) {
            $r = $i + 2;
            $value = number_format((float) $values[$i], 2, '.', '');
            $cellA = $serials === null
                ? '<c r="A'.$r.'" t="inlineStr"><is><t>'.$this->escape($label).'</t></is></c>'
                : '<c r="A'.$r.'" s="1"><v>'.number_format((float) $serials[$i], 0, '.', '').'</v></c>';
            $rows .= '<row r="'.$r.'">'.$cellA.'<c r="B'.$r.'"><v>'.$value.'</v></c></row>';
        }

        return $this->buildXlsx([
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>',
        ]);
    }

    private function emptyWorkbook(): string
    {
        return $this->chartWorkbook(['-'], [0.0]);
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function buildXlsx(array $extra): string
    {
        $path = tempnam(sys_get_temp_dir(), 'serap-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('Berkas sementara data grafik tidak dapat dibuat.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            unlink($path);
            throw new \RuntimeException('Berkas data grafik tidak dapat dibuka.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        foreach ($extra as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        try {
            if (! $zip->close()) {
                throw new \RuntimeException('Berkas data grafik gagal disimpan.');
            }
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new \RuntimeException('Berkas data grafik gagal dibaca.');
            }

            return $bytes;
        } finally {
            unlink($path);
        }
    }

    private function nvSpPr(string $name, bool $textBox = false): string
    {
        $id = $this->shapeId++;

        return '<p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$name.' '.$id.'"/><p:cNvSpPr'.($textBox ? ' txBox="1"' : '').'/><p:nvPr/></p:nvSpPr>';
    }

    private function xfrm(float $x, float $y, float $w, float $h): string
    {
        return '<a:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu($w).'" cy="'.$this->emu($h).'"/></a:xfrm>';
    }

    private function fill(?string $color, ?float $alpha = null): string
    {
        if ($color === null) {
            return '<a:noFill/>';
        }
        $tint = $alpha !== null && $alpha < 1.0 ? '<a:alpha val="'.(int) round(max(0.0, $alpha) * 100000).'"/>' : '';

        return '<a:solidFill><a:srgbClr val="'.$color.'">'.$tint.'</a:srgbClr></a:solidFill>';
    }

    private function line(?string $color, float $width): string
    {
        return $color === null
            ? '<a:ln><a:noFill/></a:ln>'
            : '<a:ln w="'.(int) round($width * 12700).'"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill></a:ln>';
    }

    private function emu(float $inches): int
    {
        return (int) round($inches * self::EMU_PER_INCH);
    }

    private function escape(string $text): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
