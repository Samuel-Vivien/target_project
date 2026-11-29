<?php

/**
 * Server-rendered charts for the report pages.
 *
 * Every chart is plain HTML built from query results: the value is printed
 * at each mark, hover/focus shows a tooltip (js/charts.js), and a
 * "Show as table" view repeats the numbers so nothing depends on colour
 * or on hovering.
 */


/**
 * Horizontal bar chart for one measure across categories.
 *
 * @param string   $title  Chart title (also names the single series).
 * @param array    $rows   List of ["label" => string, "value" => number, "note" => ?string].
 * @param callable $format Formats a value for display, e.g. 'money'.
 * @param string   $valueHeader Column heading for the value in the table view.
 */
function bar_chart(string $title, array $rows, callable $format, string $valueHeader, string $subtitle = ""): string
{
    $id = "chart-" . substr(md5($title), 0, 8);
    $max = max(array_merge([0], array_map(fn ($r) => (float) $r["value"], $rows)));
    $total = array_sum(array_map(fn ($r) => (float) $r["value"], $rows));

    ob_start();
    ?>
    <figure class="chart" aria-labelledby="<?php echo $id; ?>-title">

        <figcaption class="chart__head">
            <h2 id="<?php echo $id; ?>-title"><?php echo e($title); ?></h2>
            <?php if ($subtitle !== "") { ?><p><?php echo e($subtitle); ?></p><?php } ?>
        </figcaption>

        <?php if (!$rows) { ?>

            <p class="empty">No data for this period.</p>

        <?php } else { ?>

            <div class="hbars">
                <?php foreach ($rows as $row) {
                    $value = (float) $row["value"];
                    $share = $total > 0 ? round($value / $total * 100) : 0;
                    $p = $max > 0 ? $value / $max : 0; ?>
                    <div
                        class="hbar"
                        tabindex="0"
                        data-tip-label="<?php echo e($row["label"]); ?>"
                        data-tip-value="<?php echo e($format($value)); ?>"
                        data-tip-note="<?php echo e($share . "% of total" . (!empty($row["note"]) ? ", " . $row["note"] : "")); ?>"
                        aria-label="<?php echo e($row["label"] . ": " . $format($value)); ?>"
                    >
                        <span class="hbar__label">
                            <?php echo e($row["label"]); ?>
                            <?php if (!empty($row["note"])) { ?><small><?php echo e($row["note"]); ?></small><?php } ?>
                        </span>
                        <span class="hbar__plot">
                            <span class="hbar__fill" style="--p:<?php echo round($p, 4); ?>"></span>
                            <span class="hbar__value"><?php echo e($format($value)); ?></span>
                        </span>
                    </div>
                <?php } ?>
            </div>

            <?php echo chart_table($rows, $format, $valueHeader); ?>

        <?php } ?>

    </figure>
    <?php
    return ob_get_clean();
}


/**
 * One segmented bar per row, split into stock bands (out / low / medium / in stock).
 *
 * @param array $rows List of ["label" => string, "parts" => ["out" => n, "low" => n, "medium" => n, "ok" => n]].
 */
function band_chart(string $title, array $rows, string $subtitle = ""): string
{
    $id = "chart-" . substr(md5($title), 0, 8);
    $bands = [
        "out" => "Out of stock",
        "low" => "Low (1 to 5)",
        "medium" => "Medium (6 to 15)",
        "ok" => "In stock (16+)",
    ];

    ob_start();
    ?>
    <figure class="chart" aria-labelledby="<?php echo $id; ?>-title">

        <figcaption class="chart__head">
            <h2 id="<?php echo $id; ?>-title"><?php echo e($title); ?></h2>
            <?php if ($subtitle !== "") { ?><p><?php echo e($subtitle); ?></p><?php } ?>
        </figcaption>

        <ul class="gauge-key chart__legend">
            <?php foreach ($bands as $key => $label) { ?>
                <li><span class="swatch swatch--<?php echo $key; ?>"></span><?php echo e($label); ?></li>
            <?php } ?>
        </ul>

        <div class="hbars">
            <?php foreach ($rows as $row) {
                $sum = array_sum($row["parts"]); ?>
                <div class="hbar hbar--segmented">
                    <span class="hbar__label">
                        <?php echo e($row["label"]); ?>
                        <small><?php echo $sum; ?> <?php echo $sum === 1 ? "product" : "products"; ?></small>
                    </span>
                    <span class="segbar">
                        <?php foreach ($bands as $key => $label) {
                            $count = (int) ($row["parts"][$key] ?? 0);
                            if ($count === 0) {
                                continue;
                            }
                            $share = $count / max(1, $sum); ?>
                            <span
                                class="segbar__part segbar__part--<?php echo $key; ?>"
                                style="flex-grow:<?php echo $count; ?>"
                                tabindex="0"
                                data-tip-label="<?php echo e($row["label"] . ", " . strtolower($label)); ?>"
                                data-tip-value="<?php echo $count . ($count === 1 ? " product" : " products"); ?>"
                                data-tip-note="<?php echo round($share * 100); ?>% of this store's products"
                                aria-label="<?php echo e($row["label"] . ", " . $label . ": " . $count); ?>"
                            ><?php echo $share >= 0.12 ? $count : ""; ?></span>
                        <?php } ?>
                    </span>
                </div>
            <?php } ?>
        </div>

        <details class="chart__table">
            <summary>Show as table</summary>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Store</th>
                            <?php foreach ($bands as $label) { ?><th class="num"><?php echo e($label); ?></th><?php } ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row) { ?>
                            <tr>
                                <td><?php echo e($row["label"]); ?></td>
                                <?php foreach ($bands as $key => $label) { ?>
                                    <td class="num"><?php echo (int) ($row["parts"][$key] ?? 0); ?></td>
                                <?php } ?>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </details>

    </figure>
    <?php
    return ob_get_clean();
}


/** Collapsible table view of a bar chart's data. */
function chart_table(array $rows, callable $format, string $valueHeader): string
{
    ob_start();
    ?>
    <details class="chart__table">
        <summary>Show as table</summary>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th class="num"><?php echo e($valueHeader); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <td>
                                <?php echo e($row["label"]); ?>
                                <?php if (!empty($row["note"])) { ?><span class="cell-sub"><?php echo e($row["note"]); ?></span><?php } ?>
                            </td>
                            <td class="num"><?php echo e($format((float) $row["value"])); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </details>
    <?php
    return ob_get_clean();
}


/** Script tag for the shared chart tooltip. */
function chart_script(): string
{
    return '<script src="' . e(asset_url("js/charts.js")) . '" defer></script>';
}
