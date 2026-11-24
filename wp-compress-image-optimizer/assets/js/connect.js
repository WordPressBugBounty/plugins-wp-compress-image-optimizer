jQuery(document).ready(function ($) {


    function showProApiKey() {
        $('.wpc-pro-version-btn').on('click', function (e) {
            e.preventDefault();
            $('.wps-ic-selection-form').fadeOut(function () {
                $('.wps-ic-pro-form-field').show();
            });
            return false;
        });
    }


    function popupModes(data) {
        WPCSwal.fire({
            title: '',
            position: 'center',
            html: jQuery('#select-mode').html(),
            width: 1050,
            showCloseButton: false,
            showCancelButton: false,
            showConfirmButton: false,
            allowOutsideClick: true,
            customClass: {
                container: 'no-padding-popup-bottom-bg switch-legacy-popup',
            },
            onOpen: function () {
                var modes_popup = $('.swal2-container .ajax-settings-popup');

                if (data.liveMode == '1') {
                    $('.wpc-popup-options', modes_popup).show();
                    $('.wpc-popup-options .form-check-input', modes_popup).attr('checked', 'checked');
                }

                selectModesTrigger(data);
                hookCheckbox();
                saveMode(modes_popup);
            },
            onClose: function () {
                //openConfigurePopup(popup_modal);
            }
        });
    }

    function saveMode(modes_popup) {
        var save = $('.cdn-popup-save-btn', modes_popup);
        var loading = $('.cdn-popup-loading', modes_popup);
        var content = $('.cdn-popup-content', modes_popup);
        var error = $('.wpc-mode-save-error', modes_popup);
        var label = save.find('.wpc-mode-save-label');
        var nonce = $('input[name="wpc_save_mode_nonce"]', modes_popup).val();
        var saving = false;

        save.on('click', function (e) {
            e.preventDefault();
            if (saving) return false;
            saving = true;
            error.hide();
            content.hide();
            loading.show();

            window.wpcSubmitSettingsSave(wpc_ajaxVar.ajaxurl, {
                action: 'wps_ic_save_mode',
                mode: $('div.wpc-active', modes_popup).data('mode'),
                cdn: $('.form-check-input', modes_popup).prop('checked'),
                nonce: nonce,
                activation: true
            }, function () {
                window.location.reload();
            }, function () {
                saving = false;
                loading.hide();
                content.show();
                error.show();
                label.text(label.data('retry'));
                save.trigger('focus');
            });
            return false;
        });
    }


    /**
     * Single Checkbox
     */
    function hookCheckbox() {
        $('label', '.swal2-content').on('click', function () {
            var parent = $(this).parent();
            var checkbox = $('input[type="checkbox"]', parent);
            $(checkbox).prop('checked', !$(checkbox).prop('checked'));
        });

        $('input[type="checkbox"]', '.swal2-content').on('change', function () {
            var checkbox = $(this);
            var beforeValue = $(checkbox).attr('checked');

            if (beforeValue == 'checked') {
                // It was already active, remove checked
                $(this).removeAttr('checked').prop('checked', false);
                $(parent).removeClass('active');
            } else {
                // It's not active, activate
                $(this).attr('checked', 'checked').prop('checked', true);
                $(parent).addClass('active');
            }
        });
    }


    function selectModesTrigger() {
        $('.wpc-popup-column', '.swal2-container').on('click', function (e) {
            e.preventDefault();

            var parent = $('.wpc-popup-columns', '.swal2-container');
            var selectBar = $('.wpc-select-bar .wpc-select-bar-inner', '.swal2-container');
            var selectBarValue = $(this).data('slider-bar');
            var modeSelect = $(this).data('mode');

            $(selectBar).removeClass('wpc-select-bar-width-1 wpc-select-bar-width-2 wpc-select-bar-width-3');
            $(selectBar).addClass('wpc-select-bar-width-' + selectBarValue);

            $('.wpc-popup-column', parent).removeClass('wpc-active');
            $(this).addClass('wpc-active');

            var checked = $('.form-check-input', '.wpc-popup-option-checkbox').is(':checked');

            if (modeSelect == 'safe') {
                // Safe mode - turn off CDN
                $('.form-check-input', '.wpc-popup-option-checkbox').removeAttr('checked').prop('checked', false);
            } else {
                if (!checked) {
                    $('.form-check-input', '.wpc-popup-option-checkbox').attr('checked', 'checked').prop('checked', true);
                }
            }

            return false;
        });
    }


    var wpcConnT0 = 0;
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && wpcConnT0 && (Date.now() - wpcConnT0) > 15000) {
            window.location.reload();
        }
    });

    function liteConnectPopup() {
        WPCSwal.fire({
            title: '',
            showClass: {
                popup: 'in'
            },
            html: jQuery('.wps-ic-lite-connect-form').html(),
            width: 900,
            position: 'center',
            customClass: {
                container: 'in',
                popup: 'wps-ic-lite-connect-popup'
            },
            showCloseButton: false,
            showCancelButton: false,
            showConfirmButton: false,
            allowOutsideClick: false,
            onOpen: function () {

                showProApiKey();

                jQuery('.wps-ic-connect-retry').on('click', function (e) {
                    e.preventDefault();
                    var swal = jQuery('.swal2-container');
                    // Hide ALL error + loading states
                    var allStates = jQuery('.wps-ic-site-already-connected, .wps-ic-invalid-apikey, .wps-ic-apikey-in-use, .wps-ic-unable-to-communicate, .wps-ic-loading-container', swal);
                    var form = jQuery('.wps-lite-form-container', swal);
                    // Hide everything first, then show form once
                    allStates.hide();
                    form.css('display', 'none').fadeIn(250, function() {
                        jQuery('input[name="apikey"]', swal).val('').focus();
                    });
                    return false;
                });

                var swal_container = $('.swal2-container');
                var form = $('#wps-ic-connect-form', swal_container);
                var submitBtn = $('.wps-ic-submit-btn', swal_container);

                $('.wps-ic-lite-input-container', swal_container).on('click', function () {
                    $('.wps-ic-lite-input-container', swal_container).removeClass('wpc-error');
                });


                var form_container = $('.wps-lite-form-container', swal_container);
                var success_message = $('.wps-ic-success-message-container', swal_container);
                var error_message_container = $('.wps-ic-error-message-container', swal_container);
                var error_message_text = $('.wps-ic-invalid-apikey', swal_container);
                var unableToCommunicate = $('.wps-ic-unable-to-communicate', swal_container);
                var apikeyInUse = $('.wps-ic-apikey-in-use', swal_container);
                var already_connected = $('.wps-ic-site-already-connected', swal_container);
                var wpcStates = $('.wps-ic-site-already-connected, .wps-ic-invalid-apikey, .wps-ic-apikey-in-use, .wps-ic-unable-to-communicate', swal_container);
                var success_message_text = $('.wps-ic-success-message-container-text', swal_container);
                var success_message_choice_text = $('.wps-ic-success-message-choice-container-text', swal_container);
                var success_message_buttons = $('.wps-ic-success-message-choice-container-text a', swal_container);
                var finishing = $('.wps-ic-finishing-container', swal_container);
                var loader = $('.wps-ic-loading-container', swal_container);
                var loaderLite = $('.wpc-loading-lite', swal_container);
                var tests = $('.wps-ic-tests-container', swal_container);
                var init = $('.wps-ic-init-container', swal_container);
                var left = $('.wps-lite-connect-left', swal_container);
                var wpcRefusalText = function (response) {
                    var t = (response && response.data && typeof response.data.text === 'string') ? response.data.text : '';
                    return t.substring(0, 300);
                };
                var wpcRefusalShow = function (text) {
                    var h2 = $('h2', error_message_text).first();
                    if (typeof h2.data('wpcOrig') === 'undefined') {
                        h2.data('wpcOrig', h2.text());
                    }
                    h2.text(text);
                    $(error_message_text).show();
                };
                var wpcRefusalReset = function () {
                    var h2 = $('h2', error_message_text).first();
                    if (typeof h2.data('wpcOrig') !== 'undefined') {
                        h2.text(h2.data('wpcOrig'));
                    }
                };


                $('.wps-use-lite').on('click', function (e) {
                    e.preventDefault();

                    var nonce = $('input[name="nonce"]', swal_container).val();
                    var apikey = $('input[name="apikey"]', form_container).val();


                    wpcStates.hide();
                    wpcRefusalReset();
                    $(init, swal_container).hide();
                    $(form_container).hide();
                    $(loader).hide();
                    $(loaderLite).show();


                    wpcConnT0 = Date.now();
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        timeout: 30000,
                        data: {
                            action: 'wps_lite_connect',
                            nonce: nonce
                        }
                    }).done(function (response) {
                        wpcConnT0 = 0;
                        if (response && response.success) {
                            // Connect
                            wpcConnT0 = Date.now() - 16000;
                            $('.wps-ic-connect-inner').addClass('padded');
                            WPCSwal.close();
                            window.location.reload();
                        } else {
                            $(loader).hide();
                            $(loaderLite).hide();
                            $(form_container).hide();
                            wpcStates.hide();
                            if (wpcRefusalText(response) !== '') {
                                wpcRefusalShow(wpcRefusalText(response));
                            } else {
                                $(unableToCommunicate).show();
                            }
                        }
                    }).fail(function () {
                        wpcConnT0 = 0;
                        $(loader).hide();
                        $(loaderLite).hide();
                        $(form_container).hide();
                        wpcStates.hide();
                        $(unableToCommunicate).show();
                    });

                    return false;
                });


                // The one field: an email claims the site (wpc_claim); anything else is a key or a
                // connect token and takes the keyed connect below.
                var wpcClaimState = $('.wps-ic-lite-claim-state', swal_container);
                var wpcClaimSubmit = function (value, nonce) {
                    wpcClaimState.hide();
                    $(submitBtn).prop('disabled', true).val('Setting up…');
                    $.ajax({
                        url: ajaxurl, type: 'POST', timeout: 60000,
                        data: { action: 'wpc_claim', value: value, nonce: nonce }
                    }).done(function (response) {
                        var d = (response && response.data) ? response.data : {};
                        if (response && response.success && d.state === 'linked') {
                            WPCSwal.close();
                            window.location.reload();
                            return;
                        }
                        $(submitBtn).prop('disabled', false).val(d.state === 'pending' ? 'Send again' : 'Turn on');
                        wpcClaimState.text(d.msg || 'We could not reach WP Compress. Try again in a moment.').show();
                    }).fail(function () {
                        $(submitBtn).prop('disabled', false).val('Turn on');
                        wpcClaimState.text('We could not reach WP Compress. Try again in a moment.').show();
                    });
                };

                $('#wps-ic-connect-form', swal_container).on('submit', function (e) {

                    var nonce = $('input[name="nonce"]', swal_container).val();
                    var apikey = $.trim($('input[name="apikey"]', form_container).val() || '');

                    if (apikey == '' || typeof apikey == "undefined") {
                        $('.wps-ic-lite-input-container', swal_container).addClass('wpc-error');
                        //$('.wps-ic-lite-input-field-error', swal_container).show();
                        return false;
                    }
                    if (apikey.indexOf('@') > -1) {
                        e.preventDefault();
                        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(apikey)) {
                            $('.wps-ic-lite-input-container', swal_container).addClass('wpc-error');
                            $('.wps-ic-lite-input-field-error', swal_container).show();
                            return false;
                        }
                        $('.wps-ic-lite-input-field-error', swal_container).hide();
                        wpcClaimSubmit(apikey, nonce);
                        return false;
                    }

                    wpcStates.hide();
                    wpcRefusalReset();
                    $(success_message_text).hide();
                    $(error_message_container).hide();
                    $(init, swal_container).hide();
                    $(form_container).hide();
                    $(loader).show();
                    $(left).show();
                    $(loaderLite).hide();
                    $(tests).hide();

                    wpcConnT0 = Date.now();
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        timeout: 90000,
                        data: {
                            action: 'wps_ic_live_connect',
                            apikey: apikey,
                            nonce: nonce
                        }
                    }).done(function (response) {
                        wpcConnT0 = 0;
                        var wpcMsg = (response && response.data && response.data.msg) ? response.data.msg : '';
                        if (response && response.success) {
                            wpcConnT0 = Date.now() - 16000;
                            // Inject full-page overlay so Lite dashboard never shows during reload
                            $('body').append(
                                '<div id="wpc-activation-overlay" style="position:fixed;inset:0;z-index:999999;background:#fff;display:flex;align-items:center;justify-content:center;text-align:center;">' +
                                '<div>' +
                                '<div style="width:48px;height:48px;border:3px solid #e2e8f0;border-top-color:#3b82f6;border-radius:50%;margin:0 auto 24px;animation:wpcActSpin 1s linear infinite;"></div>' +
                                '<h2 style="font-family:proxima_semibold,sans-serif;font-size:20px;color:#1e293b;margin:0 0 8px;">Setting Up Your Dashboard</h2>' +
                                '<p style="font-family:proxima_regular,sans-serif;font-size:15px;color:#64748b;margin:0;">This will only take a moment...</p>' +
                                '</div></div>' +
                                '<style>@keyframes wpcActSpin{to{transform:rotate(360deg)}}</style>'
                            );
                            WPCSwal.close();
                            window.location.reload();
                        } else {

                            // Hide loading + form, keep left illustration visible
                            $(loader).hide();
                            $(loaderLite).hide();
                            $(form_container).hide();
                            $(tests).hide();

                            wpcStates.hide();
                            if (wpcRefusalText(response) !== '') {
                                wpcRefusalShow(wpcRefusalText(response));
                            } else if (wpcMsg == 'site-already-connected') {
                                $(already_connected).show();
                            } else if (wpcMsg == 'api-issue' || wpcMsg == '') {
                                wpcStates.hide();
                                $(unableToCommunicate).show();
                            } else if (wpcMsg == 'apikey-in-use') {
                                $(apikeyInUse).show();
                            } else {
                                $(error_message_text).show();
                            }

                            // $('.wps-ic-connect-retry', swal_container).bind('click');

                        }
                    }).fail(function () {
                        wpcConnT0 = 0;
                        $(loader).hide();
                        $(loaderLite).hide();
                        $(form_container).hide();
                        $(tests).hide();
                        wpcStates.hide();
                        $(unableToCommunicate).show();
                    });

                    return false;
                });

            }
        });
    }


    liteConnectPopup();

    $('.wpc-add-access-key-btn,.wpc-add-access-key-btn-pro').on('click', function (e) {
        e.preventDefault();
        liteConnectPopup();
        return false;
    });


});