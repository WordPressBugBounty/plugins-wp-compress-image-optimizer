<?php









global $wps_ic;

wpc_bulk_reset_form();

$wpc_bulk_mode = function_exists('wpc_get_optimization_mode') ? wpc_get_optimization_mode() : 'legacy';
$wpc_bulk_smart = ($wpc_bulk_mode === 'lazy_cdn');
$wpc_sd_page = function_exists('wpc_sd_state') && wpc_sd_state() !== 'other';

?>
<div class="wrap">
    <div class="wps_ic_wrap wps_ic_settings_page wps_ic_live">

        <div class="wp-compress-header">
            <div class="wp-ic-logo-container">
                <div class="wp-compress-logo">
                    <img src="<?php echo WPS_IC_URI; ?>assets/images/main-logo.svg"/>
                </div>
            </div>
            <div class="wp-ic-header-buttons-container">
                <ul>
                    <li>
                        <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug . '&view=bulk&hash=' . time()); ?>" class="wps-ic-stop-bulk-compress wpc-action-btn wpc-action-btn--stop"
                           style="display:none;">
                            <span class="wpc-action-btn-icon" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="3" y="3" width="3" height="8" rx="1" fill="currentColor"/><rect x="8" y="3" width="3" height="8" rx="1" fill="currentColor"/></svg>
                            </span>
                            <span class="wpc-action-btn-label"><?php esc_html_e('Stop Optimization', WPS_IC_TEXTDOMAIN); ?></span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug . '&view=bulk&hash=' . time()); ?>" class="wps-ic-stop-bulk-restore wpc-action-btn wpc-action-btn--ghost wpc-action-btn--pause"
                           style="display:none;">
                            <span class="wpc-action-btn-icon" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="3" y="3" width="3" height="8" rx="1" fill="currentColor"/><rect x="8" y="3" width="3" height="8" rx="1" fill="currentColor"/></svg>
                            </span>
                            <span class="wpc-action-btn-label"><?php esc_html_e('Pause Restore', WPS_IC_TEXTDOMAIN); ?></span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug); ?>" class="wpc-btn-return wpc-action-btn wpc-action-btn--primary">
                            <span class="wpc-action-btn-label"><?php esc_html_e('Return to Dashboard', WPS_IC_TEXTDOMAIN); ?></span>
                            <span class="wpc-action-btn-icon wpc-action-btn-icon--right" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M5 3l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                        </a>
                    </li>
                </ul>
            </div>
            <div class="clearfix"></div>
        </div>


        <div class="wp-compress-pre-wrapper-no-shadow">

            <div class="wp-compress-bulk-area">
                <?php
                




                $bulkProcess = function_exists('wpc_bulk_process_active') ? wpc_bulk_process_active() : get_option('wps_ic_bulk_process');
                if ($wpc_bulk_smart && ($bulkProcess['status'] ?? '') === 'compressing') {
                    $bulkProcess = false;
                }
                
                $libraryStatus = wps_ic_image_library::counts();
                $uncompressedImages = $libraryStatus['population'];
                $compressedImages = $libraryStatus['compressed'];
                
                
                
                if (!class_exists('wps_ic_admin_notice')) {
                    class_exists('wps_ic_notices');   
                }
                $wpc_missing_row = function ($n, $class) use ($wps_ic) {
                    $one = __('%s image has no file on disk', WPS_IC_TEXTDOMAIN);
                    $many = __('%s images have no file on disk', WPS_IC_TEXTDOMAIN);
                    return wps_ic_admin_notice::render_inline(
                        'warning',
                        sprintf($n === 1 ? $one : $many, number_format_i18n($n)),
                        admin_url('options-general.php?page=' . $wps_ic::$slug . '&view=missing-files'),
                        __('see which', WPS_IC_TEXTDOMAIN),
                        trim('wpc-bulk-splash-meta-row wpc-bulk-missing-row ' . $class),
                        ['data-one' => $one, 'data-many' => $many]
                    );
                };

                $prepare_compress = 'display:none;';
                $prepare_restore = 'display:none;';
                $bulk = '';
                $show_bulk = 'display:none;';
                $compress_bulk_4boxes = 'display: flex;';
                $prepare_restore = 'display:none;';

                if (!empty($bulkProcess['status'])) {
                    if ($bulkProcess['status'] == 'compressing') {
                        $prepare_compress = 'display:block;';
                        $prepare_restore = 'display:none;';
                        $bulk = 'display:none;';
                        $show_bulk = 'display:block;';
                        $compress_bulk_4boxes = 'display: none;';
                        $prepare_restore = 'display:none;';
                    } else {
                        $prepare_compress = 'display:none;';
                        $prepare_restore = 'display:block;';
                        $bulk = 'display:none;';
                        $show_bulk = 'display:block;';
                        $compress_bulk_4boxes = 'display: none;';
                        $prepare_restore = 'display:none;';
                    }
                }

                ?>

                <?php if ($wpc_sd_page) { include __DIR__ . '/bulk-smart.php'; } else { ?>
                


                <?php $bothEmpty = ($uncompressedImages === 0 && $compressedImages === 0); ?>
                <?php
                $wpc_eov_note = '';
                if (function_exists('wpc_encode_on_view_formats_off') && wpc_encode_on_view_formats_off('bulk')) {
                    $wpc_eov_format = function_exists('wpc_encode_on_view_format_now') && wpc_encode_on_view_format_now() === 'webp' ? 'WebP' : 'AVIF';
                    $wpc_eov_note = sprintf(__('%s copies are now made the first time a page shows each image, so bulk optimization no longer creates them.', WPS_IC_TEXTDOMAIN), $wpc_eov_format);
                    if (function_exists('wpc_should_rewrite_jpeg_inplace') && wpc_should_rewrite_jpeg_inplace()) {
                        $wpc_eov_note .= ' ' . __('Original files are still compressed.', WPS_IC_TEXTDOMAIN);
                    }
                }
                ?>
                <div class="<?php echo $bothEmpty ? 'wpc-bulk-splash-empty-wrap' : 'wpc-bulk-splash'; ?>" id="bulk-start-container" style="<?php echo $bulk; ?>">

                    <?php if ($bothEmpty) { ?>

                        <div class="wpc-bulk-splash-empty">
                            <div class="wpc-bulk-splash-empty-icon">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <h2 class="wpc-bulk-splash-empty-title"><?php esc_html_e('Your library is fully optimized', WPS_IC_TEXTDOMAIN); ?></h2>
                            <p class="wpc-bulk-splash-empty-subtitle"><?php
                                if ($wpc_bulk_smart) {
                                    esc_html_e('All your images are optimized and there are no compressed images to restore. New uploads are optimized when visitors first view them — return here any time.', WPS_IC_TEXTDOMAIN);
                                } elseif ($wpc_bulk_mode === 'manual') {
                                    esc_html_e('All your images have been compressed and there are no compressed images to restore. Compress new uploads from the Media Library — return here any time.', WPS_IC_TEXTDOMAIN);
                                } else {
                                    esc_html_e('All your images have been compressed and there are no compressed images to restore. New uploads are optimized automatically — return here any time.', WPS_IC_TEXTDOMAIN);
                                }
                            ?></p>
                            <?php if ($wpc_bulk_mode === 'legacy' && wpc_sd_writer_allowed()) { ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="wpc_sd_resume">
                                    <?php wp_nonce_field('wpc_sd_resume'); ?>
                                    <button type="submit" class="wpc-action-btn wpc-action-btn--primary"><?php esc_html_e('Switch to Smart Delivery', WPS_IC_TEXTDOMAIN); ?></button>
                                </form>
                            <?php } ?>
                            <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug); ?>" class="wpc-bulk-splash-empty-cta">
                                <?php esc_html_e('Return to Dashboard', WPS_IC_TEXTDOMAIN); ?>
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M5 3l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </a>
                        </div>

                    <?php } else { ?>

                        
                        




                        <div class="wpc-bulk-splash-card wpc-bulk-splash-card--compress <?php echo $uncompressedImages > 0 ? '' : 'is-empty'; ?>">
                            <div class="wpc-bulk-splash-icon" aria-hidden="true">
                                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            </div>
                            <div class="wpc-bulk-splash-eyebrow"><span class="wpc-bulk-splash-eyebrow-dot" aria-hidden="true"></span><?php esc_html_e('Recommended', WPS_IC_TEXTDOMAIN); ?></div>
                            <h2 class="wpc-bulk-splash-title"><?php echo $wpc_bulk_mode === 'legacy' ? esc_html__('Smart Delivery', WPS_IC_TEXTDOMAIN) : esc_html__('Bulk Compress', WPS_IC_TEXTDOMAIN); ?></h2>

                            <div class="wpc-bulk-splash-count">
                                <span class="wpc-bulk-splash-count-num" <?php if ($uncompressedImages > 0) echo 'data-count-to="' . (int) $uncompressedImages . '"'; ?>>
                                    <?php echo number_format_i18n((int) $uncompressedImages); ?>
                                </span>
                                <span class="wpc-bulk-splash-count-label">
                                    <?php if ($uncompressedImages > 0 && $wpc_bulk_smart) {
                                        echo esc_html(_n('image waiting for a first view', 'images waiting for a first view', $uncompressedImages, WPS_IC_TEXTDOMAIN));
                                    } elseif ($uncompressedImages > 0) {
                                        echo esc_html(_n('image ready to optimize', 'images ready to optimize', $uncompressedImages, WPS_IC_TEXTDOMAIN));
                                    } else {
                                        esc_html_e('images already optimized', WPS_IC_TEXTDOMAIN);
                                    } ?>
                                </span>
                            </div>
                            <div class="wpc-bulk-splash-meta">
                                <div class="wpc-bulk-splash-meta-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                                    <?php if ($wpc_bulk_smart) { esc_html_e('Smart Delivery is on: images are optimized as visitors view them', WPS_IC_TEXTDOMAIN); } elseif ($wpc_eov_note !== '') { echo esc_html($wpc_eov_note); } else { esc_html_e('Modern AVIF / WebP variants generated alongside originals', WPS_IC_TEXTDOMAIN); } ?>
                                </div>
                                <?php if ($wpc_bulk_smart && $wpc_eov_note !== '') { ?>
                                <div class="wpc-bulk-splash-meta-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                                    <?php echo esc_html($wpc_eov_note); ?>
                                </div>
                                <?php } ?>
                                <div class="wpc-bulk-splash-meta-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    <?php esc_html_e('Restoring compressed originals requires a local backup', WPS_IC_TEXTDOMAIN); ?>
                                </div>
                                <?php if (!empty($libraryStatus['missing'])) {
                                    echo $wpc_missing_row((int) $libraryStatus['missing'], 'wpc-bulk-splash-meta-row--missing');
                                } ?>
                            </div>
                            <?php if ($wpc_bulk_mode === 'legacy' && wpc_sd_writer_allowed()) { ?>
                                <p class="wpc-bulk-splash-meta-row"><?php esc_html_e('Optimize images as visitors view them. No bulk run needed.', WPS_IC_TEXTDOMAIN); ?></p>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="wpc_sd_resume">
                                    <?php wp_nonce_field('wpc_sd_resume'); ?>
                                    <button type="submit" class="wpc-action-btn wpc-action-btn--primary"><?php esc_html_e('Switch to Smart Delivery', WPS_IC_TEXTDOMAIN); ?></button>
                                </form>
                            <?php } ?>
                            <?php if ($uncompressedImages > 0) { ?>
                                <?php if ($wpc_bulk_mode === 'legacy') { ?>
                                    <details><summary><?php esc_html_e('Run a full bulk compression instead', WPS_IC_TEXTDOMAIN); ?></summary>
                                <?php } ?>
                                <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug . '&view=bulk&action=compress'); ?>"
                                   class="button button-primary button-start-bulk-compress">
                                    <span class="wpc-bulk-splash-btn-text"><?php if ($wpc_bulk_smart) { esc_html_e('Optimize waiting images now', WPS_IC_TEXTDOMAIN); } else { esc_html_e('Start Bulk Compress', WPS_IC_TEXTDOMAIN); } ?></span>
                                    <svg class="wpc-bulk-splash-btn-chevron" width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M5 3l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </a>
                                <?php if ($wpc_bulk_mode === 'legacy') { ?></details><?php } ?>
                            <?php } else { ?>
                                <div class="wpc-bulk-splash-badge wpc-bulk-splash-badge--complete" aria-disabled="true">
                                    <svg class="wpc-bulk-splash-badge-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
                                    <span><?php esc_html_e('All Images Optimized', WPS_IC_TEXTDOMAIN); ?></span>
                                </div>
                            <?php } ?>
                        </div>

                        
                        



                        <div class="wpc-bulk-splash-card wpc-bulk-splash-card--restore <?php echo $compressedImages > 0 ? '' : 'is-empty'; ?>">
                            <div class="wpc-bulk-splash-icon" aria-hidden="true">
                                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                            </div>
                            <div class="wpc-bulk-splash-eyebrow"><span class="wpc-bulk-splash-eyebrow-dot" aria-hidden="true"></span><?php esc_html_e('Reverses optimization', WPS_IC_TEXTDOMAIN); ?></div>
                            <h2 class="wpc-bulk-splash-title"><?php esc_html_e('Bulk Restore', WPS_IC_TEXTDOMAIN); ?></h2>

                            <div class="wpc-bulk-splash-count">
                                <span class="wpc-bulk-splash-count-num" <?php if ($compressedImages > 0) echo 'data-count-to="' . (int) $compressedImages . '"'; ?>>
                                    <?php echo number_format_i18n((int) $compressedImages); ?>
                                </span>
                                <span class="wpc-bulk-splash-count-label">
                                    <?php if ($compressedImages > 0) {
                                        echo esc_html(_n('image selected for restore', 'images selected for restore', $compressedImages, WPS_IC_TEXTDOMAIN));
                                    } else {
                                        esc_html_e('images to restore', WPS_IC_TEXTDOMAIN);
                                    } ?>
                                </span>
                            </div>
                            <div class="wpc-bulk-splash-meta">
                                <div class="wpc-bulk-splash-meta-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 1-9 9m0 0a9 9 0 0 1-9-9m9 9V3m9 9H3"/></svg>
                                    <?php esc_html_e('Original files returned to your media library', WPS_IC_TEXTDOMAIN); ?>
                                </div>
                                <div class="wpc-bulk-splash-meta-row">
                                    <?php echo wps_ic_admin_notice::warning_icon(); ?>
                                    <?php esc_html_e('Compressed variants will be discarded', WPS_IC_TEXTDOMAIN); ?>
                                </div>
                            </div>
                            <?php if ($compressedImages > 0) { ?>
                                <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug . '&view=bulk&action=restore'); ?>"
                                   class="button button-primary button-start-bulk-restore">
                                    <span class="wpc-bulk-splash-btn-text"><?php esc_html_e('Start Bulk Restore', WPS_IC_TEXTDOMAIN); ?></span>
                                    <svg class="wpc-bulk-splash-btn-chevron" width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M5 3l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </a>
                            <?php } else { ?>
                                <div class="wpc-bulk-splash-badge wpc-bulk-splash-badge--ghost" aria-disabled="true">
                                    <span><?php esc_html_e('Nothing to Restore', WPS_IC_TEXTDOMAIN); ?></span>
                                </div>
                            <?php } ?>
                        </div>

                    <?php } ?>

                </div>

                





                <script>
                (function () {
                    var nodes = document.querySelectorAll('.wpc-bulk-splash-count-num[data-count-to]');
                    if (!nodes.length || !window.requestAnimationFrame || document.hidden) return;
                    nodes.forEach(function (el) {
                        var target = parseInt(el.getAttribute('data-count-to'), 10) || 0;
                        if (target < 1) return;
                        var finalText = el.textContent.trim();
                        var start = null, done = false;
                        var duration = Math.min(1200, 500 + target * 8);
                        function ease(t) { return 1 - Math.pow(1 - t, 3); } // ease-out cubic
                        function finish() { done = true; el.textContent = finalText; }
                        function step(ts) {
                            if (done) return;
                            if (document.hidden) { finish(); return; }
                            if (start === null) start = ts;
                            var p = Math.min(1, (ts - start) / duration);
                            if (p < 1) { el.textContent = Math.floor(ease(p) * target).toLocaleString(); requestAnimationFrame(step); }
                            else finish();
                        }
                        el.textContent = '0';

                        setTimeout(function () { requestAnimationFrame(step); }, 380);

                        setTimeout(finish, 380 + duration + 300);
                    });
                })();
                </script>
                <?php } ?>

                
                <div class="bulk-area-inner" style="<?php echo $show_bulk; ?>">
                    <div>
                        <div class="bulk-finished" style="display:none;text-align: center;"></div>
                        




                        





                        <div class="bulk-preparing-optimize wpc-prep-skel-v2" style="<?php echo $prepare_compress; ?>">
                            




                            













                            <div class="wpc-bulk-hero wpc-prep-skel-card" style="display:flex;">
                                <div class="wpc-prep-skel-thumb" style="width: 160px; height: 110px; border-radius: 8px; flex-shrink: 0;"></div>
                                <div class="wpc-bulk-hero-body">
                                    <div class="wpc-bulk-hero-status-row">
                                        <span class="wpc-bulk-hero-live-dot" aria-hidden="true"></span>
                                        <span class="wpc-bulk-hero-status-text"><?php esc_html_e('Preparing', WPS_IC_TEXTDOMAIN); ?></span>
                                    </div>
                                    <div class="wpc-bulk-hero-headline">
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--counter" style="width: 140px; height: 36px;"></div>
                                    </div>
                                    <div class="wpc-bulk-hero-meta">
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--filename" style="width: 240px;"></div>
                                    </div>
                                </div>
                            </div>

                            


                            <div class="wpc-bulk-summary-card wpc-prep-skel-card">
                                <div class="wpc-bulk-summary-body">
                                    <div class="wpc-bulk-summary-status">
                                        <div class="wpc-bulk-now-processing">
                                            <span class="wpc-bulk-now-processing-label"><?php esc_html_e('Now processing', WPS_IC_TEXTDOMAIN); ?></span>
                                            <div class="wpc-bulk-now-processing-row">
                                                <div class="wpc-prep-skel-thumb-stack">
                                                    <div class="wpc-prep-skel-thumb"></div>
                                                    <div class="wpc-prep-skel-thumb"></div>
                                                    <div class="wpc-prep-skel-thumb"></div>
                                                </div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--title" style="width: 220px;"></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="wpc-bulk-ledger-strip" style="font-size:12px;opacity:.75;margin:4px 0 8px;"></div>
                                    <div class="wpc-bulk-summary-stats">
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--value" style="width: 72px;"></div>
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 90px;"></div>
                                        </div>
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--value" style="width: 48px;"></div>
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 82px;"></div>
                                        </div>
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--value" style="width: 80px;"></div>
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 96px;"></div>
                                        </div>
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--value" style="width: 56px;"></div>
                                            <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 102px;"></div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="wpc-bulk-summary-progress-track">
                                    <div class="wpc-prep-skel-progress-shimmer"></div>
                                </div>
                            </div>

                            
                            <div class="wpc-bulk-completion-header"><?php esc_html_e('Recently Optimized', WPS_IC_TEXTDOMAIN); ?></div>
                            <div class="wpc-bulk-feed-table wpc-prep-skel-feed">
                                <div class="wpc-bulk-feed-thead">
                                    <span><?php esc_html_e('Image', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Format', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Original', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Optimized', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Savings', WPS_IC_TEXTDOMAIN); ?></span>
                                </div>
                                <div class="wpc-bulk-completion-list">
                                    <?php for ($_i = 0; $_i < 5; $_i++) : ?>
                                        <div class="wpc-prep-skel-feed-row">
                                            <div class="wpc-prep-skel-feed-cell wpc-prep-skel-feed-cell--image">
                                                <div class="wpc-prep-skel-thumb wpc-prep-skel-thumb--row"></div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--name"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell">
                                                <div class="wpc-prep-skel-badge"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell">
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--num"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell">
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--num"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell wpc-prep-skel-feed-cell--savings">
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--bar"></div>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>
                        </div>
                        





                        <div class="bulk-preparing-restore wpc-prep-skel-v2 wpc-prep-skel-v2--restore" style="<?php echo $prepare_restore; ?>">
                            
                            <div class="wpc-restore-card wpc-prep-skel-card">
                                <div class="wpc-restore-card-body">
                                    
                                    <div class="wpc-prep-skel-restore-thumb"></div>
                                    
                                    <div class="wpc-prep-skel-restore-meta">
                                        <div class="wpc-chip-row">
                                            <span class="wpc-chip wpc-chip-active">
                                                <span class="wpc-chip-dot"></span>
                                                <?php esc_html_e('Preparing', WPS_IC_TEXTDOMAIN); ?>
                                            </span>
                                        </div>
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--filename" style="width: 280px;"></div>
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--meta" style="width: 180px;"></div>
                                    </div>
                                    
                                    <div class="wpc-prep-skel-restore-counter">
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--counter" style="width: 90px;"></div>
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 110px;"></div>
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--bytes" style="width: 70px;"></div>
                                    </div>
                                    
                                    <div class="wpc-prep-skel-restore-eta">
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--eta" style="width: 60px;"></div>
                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 32px;"></div>
                                    </div>
                                </div>
                                <div class="wpc-restore-progress-track">
                                    <div class="wpc-prep-skel-progress-shimmer"></div>
                                </div>
                            </div>

                            
                            <div class="wpc-bulk-completion-header"><?php esc_html_e('Recently Restored', WPS_IC_TEXTDOMAIN); ?></div>
                            <div class="wpc-bulk-feed-table wpc-prep-skel-feed">
                                <div class="wpc-bulk-feed-thead wpc-bulk-feed-thead--restore">
                                    <span><?php esc_html_e('Image', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Source', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Restored', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Status', WPS_IC_TEXTDOMAIN); ?></span>
                                </div>
                                <div class="wpc-bulk-completion-list">
                                    <?php for ($_i = 0; $_i < 5; $_i++) : ?>
                                        <div class="wpc-prep-skel-feed-row wpc-prep-skel-feed-row--restore">
                                            <div class="wpc-prep-skel-feed-cell wpc-prep-skel-feed-cell--image">
                                                <div class="wpc-prep-skel-thumb wpc-prep-skel-thumb--row"></div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--name"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell">
                                                <div class="wpc-prep-skel-badge"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell">
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--num"></div>
                                            </div>
                                            <div class="wpc-prep-skel-feed-cell wpc-prep-skel-feed-cell--status">
                                                <div class="wpc-prep-skel-badge wpc-prep-skel-badge--status"></div>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>
                        </div>
                        <div class="bulk-status" style="display: none;"></div>

                        




                        <div class="wpc-restore-surface" style="display: none;">

                            




                            <div class="wpc-restore-view is-active" data-view="preparing">
                                <div class="wpc-prep-skel-v2 wpc-prep-skel-v2--restore">
                                    
                                    <div class="wpc-restore-card wpc-prep-skel-card">
                                        <div class="wpc-restore-card-body">
                                            <div class="wpc-prep-skel-restore-thumb"></div>
                                            <div class="wpc-prep-skel-restore-meta">
                                                <div class="wpc-chip-row">
                                                    <span class="wpc-chip wpc-chip-active">
                                                        <span class="wpc-chip-dot"></span>
                                                        <?php esc_html_e('Preparing', WPS_IC_TEXTDOMAIN); ?>
                                                    </span>
                                                </div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--filename" style="width: 280px;"></div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--meta" style="width: 180px;"></div>
                                            </div>
                                            <div class="wpc-prep-skel-restore-counter">
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--counter" style="width: 90px;"></div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 110px;"></div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--bytes" style="width: 70px;"></div>
                                            </div>
                                            <div class="wpc-prep-skel-restore-eta">
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--eta" style="width: 60px;"></div>
                                                <div class="wpc-prep-skel-line wpc-prep-skel-line--label" style="width: 32px;"></div>
                                            </div>
                                        </div>
                                        <div class="wpc-restore-progress-track">
                                            <div class="wpc-prep-skel-progress-shimmer"></div>
                                        </div>
                                    </div>

                                    
                                    <div class="wpc-bulk-completion-header"><?php esc_html_e('Recently Restored', WPS_IC_TEXTDOMAIN); ?></div>
                                    <div class="wpc-bulk-feed-table wpc-prep-skel-feed">
                                        <div class="wpc-bulk-feed-thead wpc-bulk-feed-thead--restore">
                                            <span><?php esc_html_e('Image', WPS_IC_TEXTDOMAIN); ?></span>
                                            <span><?php esc_html_e('Source', WPS_IC_TEXTDOMAIN); ?></span>
                                            <span><?php esc_html_e('Restored', WPS_IC_TEXTDOMAIN); ?></span>
                                            <span><?php esc_html_e('Status', WPS_IC_TEXTDOMAIN); ?></span>
                                        </div>
                                        <div class="wpc-bulk-completion-list">
                                            <?php for ($_i = 0; $_i < 5; $_i++) : ?>
                                                <div class="wpc-prep-skel-feed-row wpc-prep-skel-feed-row--restore">
                                                    <div class="wpc-prep-skel-feed-cell wpc-prep-skel-feed-cell--image">
                                                        <div class="wpc-prep-skel-thumb wpc-prep-skel-thumb--row"></div>
                                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--name"></div>
                                                    </div>
                                                    <div class="wpc-prep-skel-feed-cell">
                                                        <div class="wpc-prep-skel-badge"></div>
                                                    </div>
                                                    <div class="wpc-prep-skel-feed-cell">
                                                        <div class="wpc-prep-skel-line wpc-prep-skel-line--num"></div>
                                                    </div>
                                                    <div class="wpc-prep-skel-feed-cell wpc-prep-skel-feed-cell--status">
                                                        <div class="wpc-prep-skel-badge wpc-prep-skel-badge--status"></div>
                                                    </div>
                                                </div>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="wpc-restore-view" data-view="processing">
                                <div class="wpc-restore-card">
                                    <div class="wpc-restore-card-body">
                                        <div class="wpc-restore-thumb-wrap">
                                            <div class="wpc-restore-thumb-halo" aria-hidden="true"></div>
                                            <div class="wpc-restore-thumb-img" data-field="thumb"></div>
                                        </div>
                                        <div class="wpc-restore-meta">
                                            <div class="wpc-restore-status-row">
                                                <span class="wpc-restore-live-dot" aria-hidden="true"></span>
                                                <span class="wpc-restore-status-text"><?php esc_html_e('Restoring', WPS_IC_TEXTDOMAIN); ?></span>
                                            </div>
                                            <h3 class="wpc-restore-filename" data-field="name"><?php esc_html_e('Initializing…', WPS_IC_TEXTDOMAIN); ?></h3>
                                            <div class="wpc-restore-metarow">
                                                <span data-field="size" class="wpc-restore-meta-size">—</span>
                                                <span class="wpc-restore-meta-sep" aria-hidden="true">·</span>
                                                <span data-field="file_elapsed" class="wpc-restore-meta-elapsed">—</span>
                                            </div>
                                        </div>
                                        <div class="wpc-restore-stats">
                                            <div class="wpc-restore-counter-row">
                                                <span class="wpc-counter-current" data-field="count">0</span>
                                                <span class="wpc-counter-of"><?php esc_html_e('of', WPS_IC_TEXTDOMAIN); ?></span>
                                                <span class="wpc-counter-total" data-field="total">0</span>
                                            </div>
                                            <div class="wpc-restore-counter-label"><?php esc_html_e('Images restored', WPS_IC_TEXTDOMAIN); ?></div>
                                            <div class="wpc-restore-bytes" data-field="bytes_restored">—</div>
                                        </div>
                                        <div class="wpc-restore-eta-block">
                                            <div class="wpc-restore-eta-value" data-field="eta">—</div>
                                            <div class="wpc-restore-eta-label"><?php esc_html_e('left', WPS_IC_TEXTDOMAIN); ?></div>
                                            <div class="wpc-restore-eta-avg" data-field="avg">—</div>
                                        </div>
                                    </div>
                                    <div class="wpc-restore-progress-track">
                                        <div class="wpc-restore-progress-fill" data-field="bar">
                                            <span class="wpc-restore-progress-shimmer" aria-hidden="true"></span>
                                        </div>
                                        <span class="wpc-restore-progress-label" data-field="pct">0%</span>
                                    </div>
                                </div>

                                




                                <div class="wpc-bulk-completion-header"><?php esc_html_e('Recently Restored', WPS_IC_TEXTDOMAIN); ?></div>
                                <div class="wpc-bulk-feed-table">
                                    <div class="wpc-bulk-feed-thead wpc-bulk-feed-thead--restore">
                                        <span><?php esc_html_e('Image', WPS_IC_TEXTDOMAIN); ?></span>
                                        <span><?php esc_html_e('Source', WPS_IC_TEXTDOMAIN); ?></span>
                                        <span><?php esc_html_e('Restored', WPS_IC_TEXTDOMAIN); ?></span>
                                        <span><?php esc_html_e('Status', WPS_IC_TEXTDOMAIN); ?></span>
                                    </div>
                                    <div class="wpc-bulk-completion-list" aria-live="polite">
                                        <div class="wpc-restore-feed-inner" data-field="recent"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="wpc-restore-view" data-view="completed">
                                <div class="wpc-restore-complete">
                                    
                                    <div class="wpc-confetti" aria-hidden="true">
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                        <span class="wpc-confetti-piece"></span><span class="wpc-confetti-piece"></span>
                                    </div>
                                    <div class="wpc-restore-complete-icon">
                                        <span class="wpc-icon-glow" aria-hidden="true"></span>
                                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M5 13l4 4L19 7" class="wpc-check-path"/>
                                        </svg>
                                    </div>
                                    <h2 class="wpc-restore-complete-title"><?php esc_html_e('Restore Complete!', WPS_IC_TEXTDOMAIN); ?></h2>
                                    <p class="wpc-restore-complete-subtitle">
                                        <?php
                                        
                                        printf(
                                            esc_html__('Successfully restored all %s images to original quality.', WPS_IC_TEXTDOMAIN),
                                            '<strong data-field="final-count">0</strong>'
                                        );
                                        ?>
                                    </p>
                                    




                                    <div class="wpc-bulk-complete-stats">
                                        <div class="wpc-bulk-complete-stat">
                                            <div class="wpc-bulk-complete-stat-value" data-field="final-count-stat">0</div>
                                            <div class="wpc-bulk-complete-stat-label"><?php esc_html_e('Originals', WPS_IC_TEXTDOMAIN); ?></div>
                                        </div>
                                        <div class="wpc-bulk-complete-stat">
                                            <div class="wpc-bulk-complete-stat-value" data-field="final-restored">0&nbsp;B</div>
                                            <div class="wpc-bulk-complete-stat-label"><?php esc_html_e('Total Bytes', WPS_IC_TEXTDOMAIN); ?></div>
                                        </div>
                                    </div>
                                    <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug); ?>" class="wpc-action-btn wpc-action-btn--primary wpc-restore-complete-cta">
                                        <span class="wpc-action-btn-label"><?php esc_html_e('Return to Dashboard', WPS_IC_TEXTDOMAIN); ?></span>
                                        <span class="wpc-action-btn-icon wpc-action-btn-icon--right" aria-hidden="true">
                                            <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M5 3l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        </span>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="bulk-status-settings" style="display: none;"></div>
                        <div class="bulk-status-progress-bar" style="display: none;">
                            <div class="bulk-process-file-name"></div>
                            <div class="bulk-process-status"></div>
                            <div class="progress-bar-outer">
                                <div class="progress-bar-inner" style="width: 0%;"></div>
                            </div>
                        </div>
                        <div class="bulk-restore-status-progress" style="display: none;">
                            <div class="bulk-images-restored">
                                <h3>0/0</h3>
                                <h5><?php esc_html_e('Images Restored', WPS_IC_TEXTDOMAIN); ?></h5>
                            </div>
                        </div>
                        <div class="bulk-restore-status-container" style="display: none;">
                            <h4><?php esc_html_e('Image Restore Complete!', WPS_IC_TEXTDOMAIN); ?></h4>
                            <span><?php esc_html_e('We have successfully restored all of your images.', WPS_IC_TEXTDOMAIN); ?></span>
                            <div class="bulk-status-progress-bar">
                                <div class="progress-bar-outer">
                                    <div class="progress-bar-inner" style="width: 100%;"></div>
                                </div>
                            </div>
                        </div>
                        <div class="bulk-compress-status-progress" style="display: none;">
                            <div class="bulk-images-compressed">
                                <div class="icon"></div>
                                <div class="data">
                                    <h3>0/0</h3>
                                    <h5><?php esc_html_e('Original Images', WPS_IC_TEXTDOMAIN); ?></h5>
                                </div>
                            </div>
                            <div class="bulk-thumbs-compressed">
                                <div class="icon"></div>
                                <div class="data">
                                    <h3>0/0</h3>
                                    <h5><?php esc_html_e('Image files incl. sizes', WPS_IC_TEXTDOMAIN); ?></h5>
                                </div>
                            </div>
                            <div class="bulk-total-savings">
                                <div class="icon"></div>
                                <div class="data">
                                    <h3>0.0MB</h3>
                                    <h5><?php esc_html_e('Total Savings', WPS_IC_TEXTDOMAIN); ?></h5>
                                </div>
                            </div>
                            <div class="bulk-avg-reduction">
                                <div class="icon"></div>
                                <div class="data">
                                    <h3>0%</h3>
                                    <h5><?php esc_html_e('Average Savings', WPS_IC_TEXTDOMAIN); ?></h5>
                                </div>
                            </div>
                        </div>
                        



                        <div class="wpc-bulk-v2-surface" style="display: none;">

                          



                          <div class="wpc-bulk-view is-active" data-view="processing">

                            


                            




                            <div class="wpc-bulk-ribbon" style="display: none;">
                                <span class="wpc-bulk-ribbon-icon" aria-hidden="true">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                                </span>
                                <span class="wpc-bulk-ribbon-sentence" data-field="ribbon-sentence">
                                    <?php esc_html_e('Optimizing your images…', WPS_IC_TEXTDOMAIN); ?>
                                </span>
                            </div>

                            





                            <div class="wpc-bulk-hero" style="display: none;">
                                <div class="wpc-bulk-hero-thumb-wrap">
                                    <div class="wpc-bulk-hero-thumb is-loading" data-field="hero-thumb" aria-hidden="true"></div>
                                    <div class="wpc-bulk-hero-thumb-glint" aria-hidden="true"></div>
                                </div>
                                <div class="wpc-bulk-hero-body">
                                    





                                    <div class="wpc-bulk-hero-status-row">
                                        <span class="wpc-bulk-hero-live-dot" aria-hidden="true"></span>
                                        <span class="wpc-bulk-hero-status-text"><?php esc_html_e('Optimizing', WPS_IC_TEXTDOMAIN); ?></span>
                                    </div>
                                    <div class="wpc-bulk-hero-headline">
                                        <span class="wpc-bulk-hero-savings" data-field="hero-pct">0.0%</span>
                                        <span class="wpc-bulk-hero-saved-label"><?php esc_html_e('Saved', WPS_IC_TEXTDOMAIN); ?></span>
                                    </div>
                                    <div class="wpc-bulk-hero-meta">
                                        <span class="wpc-bulk-hero-filename" data-field="hero-filename"><?php esc_html_e('Warming up…', WPS_IC_TEXTDOMAIN); ?></span>
                                    </div>
                                    
                                    <div class="wpc-bulk-hero-optimizing-row" style="display:none;">
                                        <span class="wpc-chip wpc-chip-active wpc-bulk-hero-optimizing-chip">
                                            <span class="wpc-chip-dot"></span>
                                            <?php esc_html_e('Optimizing', WPS_IC_TEXTDOMAIN); ?>
                                        </span>
                                    </div>
                                    



                                    <div class="wpc-bulk-hero-variants-chip" style="display:none;">
                                        <span class="wpc-vc-total" data-field="hero-count">0</span>
                                        <span class="wpc-vc-sep">·</span>
                                        <span class="wpc-vc-jpeg" data-field="hero-jpeg">0J</span>
                                        <span class="wpc-vc-webp" data-field="hero-webp">0W</span>
                                        <span class="wpc-vc-avif" data-field="hero-avif">0A</span>
                                    </div>
                                </div>
                            </div>

                            <div class="wpc-bulk-summary-card">
                                <div class="wpc-bulk-summary-body">
                                    <div class="wpc-bulk-summary-status">
                                        


                                        <div class="wpc-chip-row" style="display:none;">
                                            <span class="wpc-chip wpc-chip-active">
                                                <span class="wpc-chip-dot"></span>
                                                <?php esc_html_e('Optimizing', WPS_IC_TEXTDOMAIN); ?>
                                            </span>
                                        </div>
                                        <div class="wpc-bulk-now-processing">
                                            <span class="wpc-bulk-now-processing-label"><?php esc_html_e('Now processing', WPS_IC_TEXTDOMAIN); ?></span>
                                            <div class="wpc-bulk-now-processing-row">
                                                <div class="wpc-bulk-active-thumbs" aria-hidden="true"></div>
                                                <span class="wpc-bulk-active-titles">—</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="wpc-bulk-ledger-strip" style="font-size:12px;opacity:.75;margin:4px 0 8px;"></div>
                                    <div class="wpc-bulk-summary-stats">
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-stat-value"><span class="wpc-bulk-counter">0 / 0</span></div>
                                            <div class="wpc-stat-label"><?php esc_html_e('Original Images', WPS_IC_TEXTDOMAIN); ?></div>
                                        </div>
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-stat-value"><span class="wpc-bulk-variants">0</span></div>
                                            <div class="wpc-stat-label"><?php esc_html_e('Image files incl. sizes', WPS_IC_TEXTDOMAIN); ?></div>
                                        </div>
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-stat-value"><span class="wpc-bulk-savings-bytes">0 B</span></div>
                                            <div class="wpc-stat-label"><?php esc_html_e('Total Savings', WPS_IC_TEXTDOMAIN); ?></div>
                                        </div>
                                        <div class="wpc-stat-tile">
                                            <div class="wpc-stat-value"><span class="wpc-bulk-savings-pct">0%</span></div>
                                            <div class="wpc-stat-label"><?php esc_html_e('Average Savings', WPS_IC_TEXTDOMAIN); ?></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="wpc-bulk-summary-progress-track">
                                    <div class="wpc-bulk-summary-progress-fill" style="width: 0%;"></div>
                                </div>
                            </div>

                            <div class="wpc-bulk-completion-header"><?php esc_html_e('Recently Optimized', WPS_IC_TEXTDOMAIN); ?></div>
                            




                            <div class="wpc-bulk-feed-table">
                                <div class="wpc-bulk-feed-thead">
                                    <span><?php esc_html_e('Image', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Format', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Original', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Optimized', WPS_IC_TEXTDOMAIN); ?></span>
                                    <span><?php esc_html_e('Savings', WPS_IC_TEXTDOMAIN); ?></span>
                                </div>
                                <div class="wpc-bulk-completion-list" aria-live="polite">
                                    <div class="wpc-bulk-feed-inner"></div>
                                </div>
                            </div>

                          </div>
                          

                          



                          <div class="wpc-bulk-view" data-view="completed">
                            <div class="wpc-bulk-complete">
                              <div class="wpc-confetti" aria-hidden="true">
                                <span></span><span></span><span></span><span></span>
                                <span></span><span></span><span></span><span></span>
                                <span></span><span></span><span></span><span></span>
                                <span></span><span></span><span></span><span></span>
                              </div>
                              <div class="wpc-bulk-complete-icon">
                                <span class="wpc-icon-glow" aria-hidden="true"></span>
                                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                  <path d="M5 13l4 4L19 7" class="wpc-bulk-complete-check"/>
                                </svg>
                              </div>
                              <h2 class="wpc-bulk-complete-title"><?php esc_html_e('Optimization Complete!', WPS_IC_TEXTDOMAIN); ?></h2>
                              
                              <p class="wpc-bulk-complete-subtitle"></p>
                              
                              <div class="wpc-bulk-complete-missing" hidden>
                                <?php echo $wpc_missing_row((int) $libraryStatus['missing'], ''); ?>
                              </div>
                              <div class="wpc-bulk-complete-stats">
                                <div class="wpc-bulk-complete-stat">
                                  <div class="wpc-bulk-complete-stat-value" data-field="final-saved">0&nbsp;B</div>
                                  <div class="wpc-bulk-complete-stat-label"><?php esc_html_e('Total Saved', WPS_IC_TEXTDOMAIN); ?></div>
                                </div>
                                <div class="wpc-bulk-complete-stat">
                                  <div class="wpc-bulk-complete-stat-value" data-field="final-pct">0%</div>
                                  <div class="wpc-bulk-complete-stat-label"><?php esc_html_e('Total Reduction', WPS_IC_TEXTDOMAIN); ?></div>
                                </div>
                              </div>
                              <a href="<?php echo admin_url('options-general.php?page=' . $wps_ic::$slug); ?>" class="wpc-action-btn wpc-action-btn--primary wpc-bulk-complete-cta">
                                <span class="wpc-action-btn-label"><?php esc_html_e('Return to Dashboard', WPS_IC_TEXTDOMAIN); ?></span>
                                <span class="wpc-action-btn-icon wpc-action-btn-icon--right" aria-hidden="true">
                                  <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M5 3l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                              </a>
                            </div>
                          </div>
                          

                        </div>

                        <div class="bulk-compress-status-progress-prepare" style="<?php echo $compress_bulk_4boxes; ?>">
                            <div class="bulk-images-compressed">
                                <div class="icon">
                                    <div class="inner"></div>
                                </div>
                                <div class="data">
                                    <div class="wpc-ic-small-thick-placeholder" style="width:60px;"></div>
                                    <div class="wpc-ic-small-thick-placeholder" style="width:120px;"></div>
                                </div>
                            </div>
                            <div class="bulk-thumbs-compressed">
                                <div class="icon">
                                    <div class="inner"></div>
                                </div>
                                <div class="data">
                                    <div class="wpc-ic-small-thick-placeholder" style="width:60px;"></div>
                                    <div class="wpc-ic-small-thick-placeholder" style="width:120px;"></div>
                                </div>
                            </div>
                            <div class="bulk-total-savings">
                                <div class="icon">
                                    <div class="inner"></div>
                                </div>
                                <div class="data">
                                    <div class="wpc-ic-small-thick-placeholder" style="width:60px;"></div>
                                    <div class="wpc-ic-small-thick-placeholder" style="width:120px;"></div>
                                </div>
                            </div>
                            <div class="bulk-avg-reduction">
                                <div class="icon">
                                    <div class="inner"></div>
                                </div>
                                <div class="data">
                                    <div class="wpc-ic-small-thick-placeholder" style="width:60px;"></div>
                                    <div class="wpc-ic-small-thick-placeholder" style="width:120px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>


            </div>

        </div>

        <?php
        
        ?>

        <?php include WPS_IC_DIR . 'templates/admin/partials/popups/bulk/popups.php'; ?>
    </div>
</div>
