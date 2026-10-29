/**
 * GiftRocketWP — Halloween Deal Admin Notice
 */
jQuery(document).ready(function ($) {
    'use strict';

    function dismissHalloweenNotice($notice, dismissAction) {
        if (typeof giftrocketHalloweenNotice !== 'undefined' && giftrocketHalloweenNotice.ajax_url) {
            $.ajax({
                url: giftrocketHalloweenNotice.ajax_url,
                type: 'POST',
                data: {
                    action: 'giftrocket_dismiss_halloween_notice',
                    dismiss_action: dismissAction,
                    nonce: giftrocketHalloweenNotice.nonce
                }
            });
        }

        $notice.fadeTo(150, 0, function () {
            $notice.slideUp(180, function () {
                $notice.remove();
            });
        });
    }

    // X button = snooze 3 days
    $(document).on('click', '.giftrocket-halloween-notice .giftrocket-hw-close', function (e) {
        e.preventDefault();
        dismissHalloweenNotice($(this).closest('.giftrocket-halloween-notice'), 'later');
    });

});
