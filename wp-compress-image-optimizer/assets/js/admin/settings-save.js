(function ($, window) {
    "use strict";

    







    window.wpcSubmitSettingsSave = function (url, data, complete, failed, acceptPending) {
        var deadline = Date.now() + 60000;
        var written = false;

        function fail() {
            failed({saved: written});
        }

        function submit(check) {
            var remaining = deadline - Date.now();
            if (remaining <= 0) {
                fail();
                return;
            }
            $.ajax({
                url: url,
                type: "POST",
                dataType: "json",
                timeout: remaining,
                data: check ? Object.assign({}, data, {save_check: 1}) : data,
                success: function (response) {
                    if (response && response.success === true) {
                        complete(response);
                    } else if (response && response.data && response.data.pending === true) {
                        written = true;
                        if (acceptPending) {
                            complete(response);
                        } else {
                            setTimeout(function () { submit(true); }, Math.min(1000, Math.max(0, deadline - Date.now())));
                        }
                    } else {
                        if (response && response.data && response.data.saved) {
                            written = true;
                        }
                        fail();
                    }
                },
                error: fail
            });
        }

        submit(false);
    };
})(jQuery, window);
