<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Minimal PowerPoint writer: native shapes, text and tables on blank 16:9 slides of a bundled template.
 *
 * Coordinates are inches; font sizes are points; colours are hex RGB without '#'.
 */
final class PptxDeck
{
    private const EMU_PER_INCH = 914400;

    private const BLANK_LAYOUT = 'slideLayout7.xml';

    /** @var list<string> */
    private array $slides = [];

    /** @var list<string> */
    private array $shapes = [];

    private string $background = 'FFFFFF';

    private int $shapeId = 1;

    public function __construct(private readonly string $templatePath) {}

    public function slide(string $background = 'FFFFFF'): self
    {
        $this->flush();
        $this->background = $background;
        $this->shapeId = 1;

        return $this;
    }

    /**
     * @param  array{line?: string, lineWidth?: float, radius?: float, shape?: string}  $options
     */
    public function rect(float $x, float $y, float $w, float $h, ?string $fill, array $options = []): self
    {
        $shape = $options['shape'] ?? (isset($options['radius']) ? 'roundRect' : 'rect');
        $adjust = isset($options['radius'])
            ? '<a:gd name="adj" fmla="val '.(int) round($options['radius'] * 100000).'"/>'
            : '';

        $this->shapes[] = '<p:sp>'.$this->nvSpPr('Shape').'<p:spPr>'.$this->xfrm($x, $y, $w, $h)
            .'<a:prstGeom prst="'.$shape.'"><a:avLst>'.$adjust.'</a:avLst></a:prstGeom>'
            .$this->fill($fill).$this->line($options['line'] ?? null, $options['lineWidth'] ?? 0.75)
            .'</p:spPr></p:sp>';

        return $this;
    }

    /**
     * A text box. $paragraphs is a string (one paragraph) or a list of paragraphs; each paragraph is a
     * string or a list of runs [text, overrides].
     *
     * @param  string|list<string|list<array{0: string, 1?: array<string, mixed>}>>  $paragraphs
     * @param  array{size?: float, color?: string, bold?: bool, align?: string, anchor?: string, fill?: string, inset?: float, spacing?: float, font?: string}  $style
     */
    public function text(float $x, float $y, float $w, float $h, string|array $paragraphs, array $style = []): self
    {
        $inset = $this->emu($style['inset'] ?? 0);
        $body = '<p:txBody><a:bodyPr wrap="square" lIns="'.$inset.'" tIns="'.$inset.'" rIns="'.$inset.'" bIns="'.$inset.'" anchor="'
            .($style['anchor'] ?? 't').'" rtlCol="0"><a:noAutofit/></a:bodyPr><a:lstStyle/>'
            .$this->paragraphs($paragraphs, $style).'</p:txBody>';

        $this->shapes[] = '<p:sp>'.$this->nvSpPr('Text', true).'<p:spPr>'.$this->xfrm($x, $y, $w, $h)
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'.$this->fill($style['fill'] ?? null).'<a:ln><a:noFill/></a:ln></p:spPr>'
            .$body.'</p:sp>';

        return $this;
    }

    /**
     * An open polyline through points given in inches.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function polyline(array $points, string $color, float $width = 2.25): self
    {
        if (count($points) < 2) {
            return $this;
        }

        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        $left = min($xs);
        $top = min($ys);
        $w = max(max($xs) - $left, 0.01);
        $h = max(max($ys) - $top, 0.01);

        $path = '';
        foreach ($points as $i => [$px, $py]) {
            $point = '<a:pt x="'.$this->emu($px - $left).'" y="'.$this->emu($py - $top).'"/>';
            $path .= $i === 0 ? "<a:moveTo>{$point}</a:moveTo>" : "<a:lnTo>{$point}</a:lnTo>";
        }

        $this->shapes[] = '<p:sp>'.$this->nvSpPr('Line').'<p:spPr>'.$this->xfrm($left, $top, $w, $h)
            .'<a:custGeom><a:avLst/><a:gdLst/><a:ahLst/><a:cxnLst/><a:rect l="0" t="0" r="r" b="b"/><a:pathLst>'
            .'<a:path w="'.$this->emu($w).'" h="'.$this->emu($h).'" fill="none">'.$path.'</a:path></a:pathLst></a:custGeom>'
            .'<a:noFill/><a:ln w="'.(int) round($width * 12700).'" cap="rnd"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:round/></a:ln>'
            .'</p:spPr></p:sp>';

        return $this;
    }

    /**
     * @param  list<float>  $columnWidths  inches
     * @param  list<list<string>>  $rows  first row is the header
     * @param  array{size?: float, rowHeight?: float, header?: string, headerText?: string, zebra?: string, align?: list<string>, highlight?: array<int, string>, color?: array<int, array<int, string>>}  $style
     */
    public function table(float $x, float $y, array $columnWidths, array $rows, array $style = []): self
    {
        $rowHeight = $style['rowHeight'] ?? 0.36;
        $size = $style['size'] ?? 11;
        $grid = implode('', array_map(fn (float $w): string => '<a:gridCol w="'.$this->emu($w).'"/>', $columnWidths));

        $body = '';
        foreach ($rows as $r => $cells) {
            $isHeader = $r === 0;
            $fill = $isHeader
                ? ($style['header'] ?? '003B45')
                : ($style['highlight'][$r] ?? (($r % 2 === 0) ? ($style['zebra'] ?? 'F4F8FA') : 'FFFFFF'));
            $body .= '<a:tr h="'.$this->emu($rowHeight).'">';
            foreach ($cells as $c => $value) {
                $color = $isHeader ? ($style['headerText'] ?? 'FFFFFF') : ($style['color'][$r][$c] ?? '101B29');
                $run = $this->run((string) $value, ['size' => $size, 'bold' => $isHeader, 'color' => $color]);
                $align = $style['align'][$c] ?? 'l';
                $body .= '<a:tc><a:txBody><a:bodyPr/><a:lstStyle/><a:p><a:pPr algn="'.$align.'"/>'.$run.'</a:p></a:txBody>'
                    .'<a:tcPr marL="91440" marR="91440" marT="45720" marB="45720" anchor="ctr">'
                    .'<a:lnL w="0"><a:noFill/></a:lnL><a:lnR w="0"><a:noFill/></a:lnR><a:lnT w="0"><a:noFill/></a:lnT>'
                    .'<a:lnB w="9525"><a:solidFill><a:srgbClr val="E5EBEE"/></a:solidFill></a:lnB>'
                    .'<a:solidFill><a:srgbClr val="'.$fill.'"/></a:solidFill></a:tcPr></a:tc>';
            }
            $body .= '</a:tr>';
        }

        $id = $this->shapeId++;
        $this->shapes[] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="'.($id + 1).'" name="Table '.$id.'"/>'
            .'<p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr><p:nvPr/></p:nvGraphicFramePr>'
            .'<p:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu(array_sum($columnWidths)).'" cy="'.$this->emu($rowHeight * count($rows)).'"/></p:xfrm>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table"><a:tbl><a:tblPr firstRow="1" bandRow="1"/>'
            .'<a:tblGrid>'.$grid.'</a:tblGrid>'.$body.'</a:tbl></a:graphicData></a:graphic></p:graphicFrame>';

        return $this;
    }

    public function count(): int
    {
        return count($this->slides) + ($this->shapes === [] ? 0 : 1);
    }

    /**
     * Write the deck to $path.
     */
    public function save(string $path, string $title): void
    {
        $this->flush();
        if ($this->slides === []) {
            throw new RuntimeException('Presentasi tidak memiliki slide.');
        }
        if (! copy($this->templatePath, $path)) {
            throw new RuntimeException('Template presentasi tidak dapat disalin.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Berkas presentasi tidak dapat dibuka.');
        }

        $ids = '';
        $relationships = '';
        $overrides = '';
        foreach ($this->slides as $i => $xml) {
            $n = $i + 1;
            $zip->addFromString("ppt/slides/slide{$n}.xml", $xml);
            $zip->addFromString("ppt/slides/_rels/slide{$n}.xml.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/'.self::BLANK_LAYOUT.'"/>'
                .'</Relationships>');
            $ids .= '<p:sldId id="'.(255 + $n).'" r:id="rIdSlide'.$n.'"/>';
            $relationships .= '<Relationship Id="rIdSlide'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$n.'.xml"/>';
            $overrides .= '<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }

        $this->patch($zip, 'ppt/presentation.xml', '</p:sldMasterIdLst>', '</p:sldMasterIdLst><p:sldIdLst>'.$ids.'</p:sldIdLst>');
        $this->patch($zip, 'ppt/_rels/presentation.xml.rels', '</Relationships>', $relationships.'</Relationships>');
        $this->patch($zip, '[Content_Types].xml', '</Types>', $overrides.'</Types>');

        $core = (string) $zip->getFromName('docProps/core.xml');
        $core = preg_replace('#<dc:title>.*?</dc:title>#s', '<dc:title>'.$this->escape($title).'</dc:title>', $core) ?? $core;
        $zip->addFromString('docProps/core.xml', $core);

        if (! $zip->close()) {
            throw new RuntimeException('Berkas presentasi gagal disimpan.');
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
        $this->shapes = [];
    }

    private function patch(ZipArchive $zip, string $name, string $search, string $replace): void
    {
        $xml = $zip->getFromName($name);
        if ($xml === false || substr_count($xml, $search) !== 1) {
            throw new RuntimeException("Template presentasi tidak valid ({$name}).");
        }
        $zip->addFromString($name, str_replace($search, $replace, $xml));
    }

    /**
     * @param  string|list<string|list<array{0: string, 1?: array<string, mixed>}>>  $paragraphs
     * @param  array<string, mixed>  $style
     */
    private function paragraphs(string|array $paragraphs, array $style): string
    {
        $xml = '';
        foreach (is_string($paragraphs) ? [$paragraphs] : $paragraphs as $paragraph) {
            $runs = is_string($paragraph) ? [[$paragraph]] : $paragraph;
            $spacing = isset($style['spacing']) ? '<a:spcBef><a:spcPts val="'.(int) round($style['spacing'] * 100).'"/></a:spcBef>' : '';
            $xml .= '<a:p><a:pPr algn="'.($style['align'] ?? 'l').'">'.$spacing.'</a:pPr>';
            foreach ($runs as $run) {
                $xml .= $this->run($run[0], ($run[1] ?? []) + $style);
            }
            $xml .= '<a:endParaRPr lang="id-ID" sz="'.(int) round(($style['size'] ?? 14) * 100).'" dirty="0"/></a:p>';
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private function run(string $text, array $style): string
    {
        return '<a:r><a:rPr lang="id-ID" sz="'.(int) round(($style['size'] ?? 14) * 100).'" b="'.(! empty($style['bold']) ? '1' : '0').'" dirty="0">'
            .'<a:solidFill><a:srgbClr val="'.($style['color'] ?? '101B29').'"/></a:solidFill>'
            .'<a:latin typeface="'.$this->escape($style['font'] ?? 'Calibri').'"/></a:rPr>'
            .'<a:t>'.$this->escape($text).'</a:t></a:r>';
    }

    private function nvSpPr(string $name, bool $textBox = false): string
    {
        $id = $this->shapeId++;

        return '<p:nvSpPr><p:cNvPr id="'.($id + 1).'" name="'.$name.' '.$id.'"/><p:cNvSpPr'.($textBox ? ' txBox="1"' : '').'/><p:nvPr/></p:nvSpPr>';
    }

    private function xfrm(float $x, float $y, float $w, float $h): string
    {
        return '<a:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu($w).'" cy="'.$this->emu($h).'"/></a:xfrm>';
    }

    private function fill(?string $color): string
    {
        return $color === null ? '<a:noFill/>' : '<a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill>';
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
