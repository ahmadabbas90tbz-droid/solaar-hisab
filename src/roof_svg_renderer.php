<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Render a responsive, scaled 2D SVG roof plan directly from the layout coordinates.
 */
function render_roof_svg(array $layout, string $areaLabel = ''): string
{
    $roofWidthMm = max(1, (int) $layout['roof_width_mm']);
    $roofLengthMm = max(1, (int) $layout['roof_length_mm']);

    $maxDrawW = 640.0;
    $maxDrawH = 420.0;
    $scale = min($maxDrawW / $roofWidthMm, $maxDrawH / $roofLengthMm);

    $drawW = round($roofWidthMm * $scale, 2);
    $drawH = round($roofLengthMm * $scale, 2);

    $padLeft = 64.0;
    $padTop = 44.0;
    $padRight = 28.0;
    $padBottom = 28.0;

    $svgW = $padLeft + $drawW + $padRight;
    $svgH = $padTop + $drawH + $padBottom;

    $titlePrefix = $areaLabel !== '' ? ($areaLabel . ': ') : '';
    $out = [];
    $out[] = sprintf(
        '<svg viewBox="0 0 %.2f %.2f" class="w-100 h-auto border rounded bg-white" role="img" aria-label="%s2D scaled roof panel layout (%s m wide by %s m long)">',
        $svgW,
        $svgH,
        e($titlePrefix),
        e($layout['roof_width_m']),
        e($layout['roof_length_m'])
    );

    // Blueprint background inside roof
    $out[] = sprintf(
        '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="#F5F8FC" stroke="#0B1930" stroke-width="2" data-role="roof-boundary" />',
        $padLeft,
        $padTop,
        $drawW,
        $drawH
    );

    // Origin & axis dimension annotations
    $out[] = sprintf(
        '<circle cx="%.2f" cy="%.2f" r="3.5" fill="#0B1930" />',
        $padLeft,
        $padTop
    );
    $out[] = sprintf(
        '<text x="%.2f" y="%.2f" font-size="11" fill="#4A5B73">(0,0) Top-Left</text>',
        $padLeft,
        $padTop - 22
    );
    $out[] = sprintf(
        '<text x="%.2f" y="%.2f" text-anchor="middle" font-size="12" font-weight="600" fill="#0B1930">Width: %s m</text>',
        $padLeft + ($drawW / 2),
        $padTop - 8,
        e(rtrim(rtrim($layout['roof_width_m'], '0'), '.'))
    );
    $out[] = sprintf(
        '<text x="%.2f" y="%.2f" text-anchor="middle" font-size="12" font-weight="600" fill="#0B1930" transform="rotate(-90 %.2f %.2f)">Length: %s m</text>',
        $padLeft - 22,
        $padTop + ($drawH / 2),
        $padLeft - 22,
        $padTop + ($drawH / 2),
        e(rtrim(rtrim($layout['roof_length_m'], '0'), '.'))
    );

    // Obstructions
    foreach ($layout['obstructions'] as $obs) {
        $ox = $padLeft + ($obs['left_mm'] * $scale);
        $oy = $padTop + ($obs['top_mm'] * $scale);
        $ow = $obs['width_mm'] * $scale;
        $oh = $obs['length_mm'] * $scale;

        $out[] = sprintf(
            '<g data-role="obstruction-group"><rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="#FDF0F2" stroke="#C4253B" stroke-width="1.5" data-role="obstruction"><title>%s (%s m × %s m at left %s m, top %s m)</title></rect>',
            $ox,
            $oy,
            $ow,
            $oh,
            e($obs['label']),
            e($obs['width_m']),
            e($obs['length_m']),
            e($obs['left_m']),
            e($obs['top_m'])
        );

        if ($ow >= 34 && $oh >= 20) {
            $out[] = sprintf(
                '<text x="%.2f" y="%.2f" text-anchor="middle" dominant-baseline="middle" font-size="11" font-weight="600" fill="#7A1221">%s</text>',
                $ox + ($ow / 2),
                $oy + ($oh / 2),
                e($obs['label'])
            );
        }
        $out[] = '</g>';
    }

    // Placed Panels (Recommended vs. Spare)
    foreach ($layout['placed_panels'] as $panelRect) {
        $px = $padLeft + ($panelRect['x_mm'] * $scale);
        $py = $padTop + ($panelRect['y_mm'] * $scale);
        $pw = $panelRect['width_mm'] * $scale;
        $ph = $panelRect['length_mm'] * $scale;
        $isRecommended = ($panelRect['role'] === 'recommended');

        if ($isRecommended) {
            $fill = '#17467A';
            $stroke = '#0B1930';
            $dash = '';
            $textColor = '#F5F8FC';
            $roleAttr = 'recommended-panel';
            $titlePrefix = 'Recommended Panel';
        } else {
            $fill = '#EBF3FB';
            $stroke = '#17467A';
            $dash = ' stroke-dasharray="4 3"';
            $textColor = '#0B1930';
            $roleAttr = 'spare-panel';
            $titlePrefix = 'Spare Position';
        }

        $out[] = sprintf(
            '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s" stroke="%s" stroke-width="1.5"%s data-role="%s"><title>%s #%d (%s m × %s m at left %s m, top %s m)</title></rect>',
            $px,
            $py,
            $pw,
            $ph,
            $fill,
            $stroke,
            $dash,
            $roleAttr,
            $titlePrefix,
            (int) $panelRect['number'],
            e($panelRect['width_m']),
            e($panelRect['length_m']),
            e($panelRect['x_m']),
            e($panelRect['y_m'])
        );

        if ($pw >= 22 && $ph >= 18) {
            $labelTxt = $isRecommended ? ('P' . (int) $panelRect['number']) : 'Spare';
            $out[] = sprintf(
                '<text x="%.2f" y="%.2f" text-anchor="middle" dominant-baseline="middle" font-size="11" font-weight="600" fill="%s">%s</text>',
                $px + ($pw / 2),
                $py + ($ph / 2),
                $textColor,
                $labelTxt
            );
        }
    }

    $out[] = '</svg>';
    return implode("\n", $out);
}

/**
 * Rotate a local rectangle [x, y, w, l] inside a roof of [rw, rl] by 0/90/180/270 deg clockwise.
 *
 * @return array{x: float, y: float, w: float, l: float}
 */
function rotate_rect_on_roof(float $x, float $y, float $w, float $l, float $rw, float $rl, int $rotDeg): array
{
    return match ($rotDeg) {
        90 => ['x' => $rl - ($y + $l), 'y' => $x, 'w' => $l, 'l' => $w],
        180 => ['x' => $rw - ($x + $w), 'y' => $rl - ($y + $l), 'w' => $w, 'l' => $l],
        270 => ['x' => $y, 'y' => $rw - ($x + $w), 'w' => $l, 'l' => $w],
        default => ['x' => $x, 'y' => $y, 'w' => $w, 'l' => $l],
    };
}

/**
 * Render an illustrative combined 2D site plan when the user arranges multiple roofs together.
 */
function render_combined_arrangement_svg(array $multiLayout): string
{
    $areas = $multiLayout['areas'] ?? [];
    if ($areas === []) {
        return '';
    }

    $minX = INF;
    $minY = INF;
    $maxX = -INF;
    $maxY = -INF;

    $transformed = [];
    foreach ($areas as $area) {
        $rw = ((int) $area['roof_width_mm']) / 1000.0;
        $rl = ((int) $area['roof_length_mm']) / 1000.0;
        $ax = (float) ($area['arrange']['x_m'] ?? 0);
        $ay = (float) ($area['arrange']['y_m'] ?? 0);
        $rot = (int) ($area['arrange']['rotation_deg'] ?? 0);
        $rotW = in_array($rot, [90, 270], true) ? $rl : $rw;
        $rotL = in_array($rot, [90, 270], true) ? $rw : $rl;

        $minX = min($minX, $ax);
        $minY = min($minY, $ay);
        $maxX = max($maxX, $ax + $rotW);
        $maxY = max($maxY, $ay + $rotL);

        $transformed[] = [
            'area' => $area,
            'ax' => $ax,
            'ay' => $ay,
            'rw' => $rw,
            'rl' => $rl,
            'rot' => $rot,
            'rotW' => $rotW,
            'rotL' => $rotL,
        ];
    }

    $spanX = max(1.0, $maxX - $minX);
    $spanY = max(1.0, $maxY - $minY);
    $scale = min(660.0 / $spanX, 380.0 / $spanY);
    $pad = 36.0;
    $svgW = ($spanX * $scale) + ($pad * 2);
    $svgH = ($spanY * $scale) + ($pad * 2);

    $out = [];
    $out[] = sprintf(
        '<svg viewBox="0 0 %.2f %.2f" class="w-100 h-auto border rounded bg-white" role="img" aria-label="Combined 2D roof arrangement plan across %d areas">',
        $svgW,
        $svgH,
        count($transformed)
    );

    foreach ($transformed as $item) {
        $area = $item['area'];
        $bx = $pad + (($item['ax'] - $minX) * $scale);
        $by = $pad + (($item['ay'] - $minY) * $scale);
        $bw = $item['rotW'] * $scale;
        $bh = $item['rotL'] * $scale;

        $out[] = sprintf(
            '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="#F5F8FC" stroke="#0B1930" stroke-width="2" data-role="arranged-roof-boundary"/>',
            $bx,
            $by,
            $bw,
            $bh
        );

        foreach ($area['layout']['obstructions'] as $obs) {
            $rotRect = rotate_rect_on_roof(
                ((int) $obs['left_mm']) / 1000.0,
                ((int) $obs['top_mm']) / 1000.0,
                ((int) $obs['width_mm']) / 1000.0,
                ((int) $obs['length_mm']) / 1000.0,
                $item['rw'],
                $item['rl'],
                $item['rot']
            );
            $out[] = sprintf(
                '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="#FDF0F2" stroke="#C4253B" stroke-width="1.3" data-role="obstruction"/>',
                $bx + ($rotRect['x'] * $scale),
                $by + ($rotRect['y'] * $scale),
                $rotRect['w'] * $scale,
                $rotRect['l'] * $scale
            );
        }

        foreach ($area['layout']['placed_panels'] as $panelRect) {
            $rotRect = rotate_rect_on_roof(
                ((int) $panelRect['x_mm']) / 1000.0,
                ((int) $panelRect['y_mm']) / 1000.0,
                ((int) $panelRect['width_mm']) / 1000.0,
                ((int) $panelRect['length_mm']) / 1000.0,
                $item['rw'],
                $item['rl'],
                $item['rot']
            );
            $isAssigned = ($panelRect['role'] === 'recommended');
            $fill = $isAssigned ? '#17467A' : '#EBF3FB';
            $stroke = $isAssigned ? '#0B1930' : '#17467A';
            $dash = $isAssigned ? '' : ' stroke-dasharray="4 3"';
            $role = $isAssigned ? 'combined-panel' : 'combined-spare-panel';
            $out[] = sprintf(
                '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s" stroke="%s" stroke-width="1.4"%s data-role="%s"/>',
                $bx + ($rotRect['x'] * $scale),
                $by + ($rotRect['y'] * $scale),
                $rotRect['w'] * $scale,
                $rotRect['l'] * $scale,
                $fill,
                $stroke,
                $dash,
                $role
            );
        }

        $hDisplay = rtrim(rtrim((string) ($area['arrange']['height_m'] ?? '0'), '0'), '.');
        $out[] = sprintf(
            '<text x="%.2f" y="%.2f" font-size="11" font-weight="700" fill="#0B1930">#%d %s (H: %s m)</text>',
            $bx + 4,
            max(14.0, $by - 6),
            (int) $area['priority'],
            e($area['name']),
            e($hDisplay === '' ? '0' : $hDisplay)
        );
    }

    $out[] = '</svg>';
    return implode("\n", $out);
}
