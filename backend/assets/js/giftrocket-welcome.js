;(function($) {
    $(document).ready(function() {

        $(document).on('click', '#wallregi_welcome_no_thanks, #wallregi_welcome_subscribe', function (e) {
            e.preventDefault();

            const button = $(this);
            const originalText = button.html();
            const adminEmail = $('#wallregi_admin_email').val();
            const actionType = button.attr('name') === 'wallregi_welcome_subscribe' ? 'subscribe' : 'no_thanks';

            // Validate email for subscribe action
            if (actionType === 'subscribe' && (!adminEmail || !isValidEmail(adminEmail))) {
                var enterEmailMsg = (typeof wp !== 'undefined' && wp.i18n && typeof wp.i18n.__ === 'function')
                    ? wp.i18n.__('Please enter a valid email address to subscribe.', 'wallet-ready-gift-cards-for-woocommerce')
                    : 'Please enter a valid email address to subscribe.';
                alert(enterEmailMsg);
                return;
            }

            // Show loading state
            var processingText = (typeof wp !== 'undefined' && wp.i18n && typeof wp.i18n.__ === 'function')
                ? wp.i18n.__('Processing...', 'wallet-ready-gift-cards-for-woocommerce')
                : 'Processing...';
            button.html('<span class="spinner is-active" style="float: none; margin: 0;"></span> ' + processingText);
            button.prop('disabled', true);

            // Make AJAX call
            $.ajax({
                url: wallregi_welcome_page.ajax_url,
                type: 'POST',
                data: {
                    action: 'wallregi_welcome_api_call',
                    nonce: wallregi_welcome_page.nonce,
                    admin_email: adminEmail,
                    type: actionType
                },
                success: function (response) {
                    if (response.success) {
                        window.location.href = response.data.url;
                    } else {
                        var errTryAgainMsg = (typeof wp !== 'undefined' && wp.i18n && typeof wp.i18n.__ === 'function')
                            ? wp.i18n.__('There was an error. Please try again.', 'wallet-ready-gift-cards-for-woocommerce')
                            : 'There was an error. Please try again.';
                        alert(errTryAgainMsg);
                        button.html(originalText);
                        button.prop('disabled', false);
                    }
                }
            });
        });

        // Email validation function
        function isValidEmail(email) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return emailRegex.test(email);
        }

    });
})(jQuery);