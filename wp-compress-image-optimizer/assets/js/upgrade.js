jQuery(document).ready(function ($) {

    var wpcConnT0 = 0;
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && wpcConnT0 && (Date.now() - wpcConnT0) > 15000) {
            window.location.reload();
        }
    });

    window.lockedPopup = function lockedPopup() {
        WPCSwal.fire({
            title: '',
            showClass: {
                popup: 'in'
            },
            html: jQuery('.wps-ic-lite-locked-form').html(),
            width: 900,
            position: 'center',
            customClass: {
                container: 'in',
                popup: 'wps-ic-lite-connect-popup'
            }, //customClass:'wps-ic-connect-popup',
            showCloseButton: false,
            showCancelButton: false,
            showConfirmButton: false,
            allowOutsideClick: true,
            onOpen: function () {

                $('.wps-ic-connect-retry').on('click', function (e) {
                    e.preventDefault();
                    lockedPopup();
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
                var already_connected = $('.wps-ic-site-already-connected', swal_container);
                var apikeyInUse = $('.wps-ic-apikey-in-use', swal_container);
                var success_message_text = $('.wps-ic-success-message-container-text', swal_container);
                var success_message_choice_text = $('.wps-ic-success-message-choice-container-text', swal_container);
                var success_message_buttons = $('.wps-ic-success-message-choice-container-text a', swal_container);
                var finishing = $('.wps-ic-finishing-container', swal_container);
                var loader = $('.wps-ic-loading-container', swal_container);
                var loaderLite = $('.wpc-loading-lite', swal_container);
                var tests = $('.wps-ic-tests-container', swal_container);
                var init = $('.wps-ic-init-container', swal_container);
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

                $('.wps-use-lite', swal_container).on('click', function(e){
                    e.preventDefault();
                    WPCSwal.close();
                    return false;
                });

                $('#wps-ic-connect-form', swal_container).on('submit', function (e) {

                    var nonce = $('input[name="nonce"]', swal_container).val();
                    var apikey = $('input[name="apikey"]', form_container).val();

                    if (apikey == '' || typeof apikey == "undefined") {
                        $('.wps-ic-lite-input-container', swal_container).addClass('wpc-error');
                        //$('.wps-ic-lite-input-field-error', swal_container).show();
                        return false;
                    }

                    $(already_connected).hide();
                    wpcRefusalReset();
                    $(error_message_text).hide();
                    $(success_message_text).hide();
                    $(error_message_container).hide();
                    $(init, swal_container).hide();
                    $(form_container).hide();
                    $(loader).show();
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
                            // Not OK
                            // msg = 'Your api key does not match our records.';
                            //                 title = 'API Key Validation';

                            if (wpcRefusalText(response) !== '') {
                                wpcRefusalShow(wpcRefusalText(response));
                                $(error_message_container).show();
                                $(success_message_choice_text).hide();
                                $(success_message_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            } else if (wpcMsg == 'site-already-connected') {
                                $(already_connected).show();
                                $(error_message_container).show();
                                $(error_message_text).hide();
                                $(success_message_choice_text).hide();
                                $(success_message_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            } else if (wpcMsg == 'apikey-in-use') {
                                $(apikeyInUse).show();
                                $(error_message_container).show();
                                $(error_message_text).hide();
                                $(success_message_choice_text).hide();
                                $(success_message_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            } else {
                                $(error_message_text).show();
                                $(error_message_container).show();
                                $(success_message_text).hide();
                                $(success_message_choice_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            }

                            // $('.wps-ic-connect-retry', swal_container).bind('click');

                        }
                    }).fail(function () {
                        wpcConnT0 = 0;
                        $(loader).hide();
                        $(tests).hide();
                        $(form_container).hide();
                        $(error_message_text).show();
                        $(error_message_container).show();
                    });

                    return false;
                });

            }
        });
    }


    window.liteConnectPopup = function liteConnectPopup() {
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
            }, //customClass:'wps-ic-connect-popup',
            showCloseButton: false,
            showCancelButton: false,
            showConfirmButton: false,
            allowOutsideClick: true,
            onOpen: function () {

                $('.wps-ic-connect-retry').on('click', function (e) {
                    e.preventDefault();
                    liteConnectPopup();
                    return false;
                });

                var swal_container = $('.swal2-container');
                var form = $('#wps-ic-connect-form', swal_container);
                var submitBtn = $('.wps-ic-submit-btn', swal_container);

                $('.wps-ic-lite-input-container', swal_container).on('click', function () {
                    $('.wps-ic-lite-input-container', swal_container).removeClass('wpc-error');
                    //$('.wps-ic-lite-input-field-error', swal_container).fadeOut(500);
                });


                var form_container = $('.wps-lite-form-container', swal_container);
                var success_message = $('.wps-ic-success-message-container', swal_container);
                var error_message_container = $('.wps-ic-error-message-container', swal_container);
                var error_message_text = $('.wps-ic-invalid-apikey', swal_container);
                var already_connected = $('.wps-ic-site-already-connected', swal_container);
                var success_message_text = $('.wps-ic-success-message-container-text', swal_container);
                var success_message_choice_text = $('.wps-ic-success-message-choice-container-text', swal_container);
                var success_message_buttons = $('.wps-ic-success-message-choice-container-text a', swal_container);
                var finishing = $('.wps-ic-finishing-container', swal_container);
                var loader = $('.wps-ic-loading-container', swal_container);
                var loaderLite = $('.wpc-loading-lite', swal_container);
                var tests = $('.wps-ic-tests-container', swal_container);
                var init = $('.wps-ic-init-container', swal_container);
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
                    WPCSwal.close();
                    return false;
                });


                $('#wps-ic-connect-form', swal_container).on('submit', function (e) {

                    var nonce = $('input[name="nonce"]', swal_container).val();
                    var apikey = $('input[name="apikey"]', form_container).val();

                    if (apikey == '' || typeof apikey == "undefined") {
                        $('.wps-ic-lite-input-container', swal_container).addClass('wpc-error');
                        //$('.wps-ic-lite-input-field-error', swal_container).show();
                        return false;
                    }

                    $(already_connected).hide();
                    wpcRefusalReset();
                    $(error_message_text).hide();
                    $(success_message_text).hide();
                    $(error_message_container).hide();
                    $(init, swal_container).hide();
                    $(form_container).hide();
                    $(loader).show();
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
                            // Not OK
                            // msg = 'Your api key does not match our records.';
                            //                 title = 'API Key Validation';

                            if (wpcRefusalText(response) !== '') {
                                wpcRefusalShow(wpcRefusalText(response));
                                $(error_message_container).show();
                                $(success_message_choice_text).hide();
                                $(success_message_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            } else if (wpcMsg == 'site-already-connected') {
                                $(already_connected).show();
                                $(error_message_container).show();
                                $(error_message_text).hide();
                                $(success_message_choice_text).hide();
                                $(success_message_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            } else {
                                $(error_message_text).show();
                                $(error_message_container).show();
                                $(success_message_text).hide();
                                $(success_message_choice_text).hide();
                                $(success_message).hide();
                                $(loader).hide();
                                $(tests).hide();
                            }

                            // $('.wps-ic-connect-retry', swal_container).bind('click');

                        }
                    }).fail(function () {
                        wpcConnT0 = 0;
                        $(loader).hide();
                        $(tests).hide();
                        $(form_container).hide();
                        $(error_message_text).show();
                        $(error_message_container).show();
                    });

                    return false;
                });

            }
        });
    }


    $('.wpc-add-access-key-btn,.wpc-add-access-key-btn-pro').on('click', function (e) {
        e.preventDefault();
        liteConnectPopup();
        return false;
    });


    $('.wpc-lite-locked-advanced').on('click', function (e) {
        e.preventDefault();
        liteConnectPopup();
        return false;
    });


});