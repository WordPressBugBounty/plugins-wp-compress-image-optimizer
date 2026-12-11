<div class="wp-compress-pre-wrapper-v4">

    <div class="wpc-box-title no-separator wp-compress-pre-subheader">
        <h3 style="line-height: 47px"><?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: templates/admin/partials/v4/liteChart.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.28
 */
 echo esc_html__('Compression Report', WPS_IC_TEXTDOMAIN); ?> <span class="wpc-sample-badge" style="display:none;"><?php echo esc_html__('SAMPLE DATA', WPS_IC_TEXTDOMAIN); ?><span class="wpc-sample-tooltip"><?php echo esc_html__('Currently showing sample data, live stats will appear automatically within 1–2 hours.', WPS_IC_TEXTDOMAIN); ?></span></span></h3>
        <ul>
            <li><span class="legend-original"></span>Original Size</li>
            <li><span class="legend-after"></span>After Optimization</li>
        </ul>
    </div>
    <div class="wpc-box-content">

    <div class="wp-compress-chart" style="height: 400px;">
     <canvas id="wpc-canvas"></canvas>
    </div>
    </div>

</div>