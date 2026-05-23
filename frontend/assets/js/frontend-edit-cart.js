
/*=========================================
* CART PAGE EDIT GIFTCARD FORM DATA START
*========================*/


let selectedGiftcardPrice = null; // Global variable for selected price
let currentCartItemKey = '';      // Global variable for current cart item key

function wallregiBuildUploadTileHtml(uploadIconUrl) {
    const pro = window.wallregi_ajax_object && window.wallregi_ajax_object.pro_image_upload;
    const guestLocked = !!(pro && pro.guestUploadLocked);
    const previewLi = `
        <li class="wallregi_item wallregi_preview_item" onclick="wallregiGiftCardImagePreview(this);" style="display: none;">
            <figure class="wallregi_image_item wallregi_preview_container">
                <img class="wallregi_preview_img" src="" alt="Uploaded preview">
            </figure>
        </li>`;

    if (guestLocked) {
        const messages = (pro && pro.messages) ? pro.messages : {};
        const hint = messages.loginPlaceholder || messages.loginRequired || '';
        const linkText = messages.loginLink || 'Log in';
        const loginUrl = (pro && pro.loginUrl) ? String(pro.loginUrl).replace(/"/g, '&quot;') : '#';
        const safeHint = String(hint).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const safeLink = String(linkText).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const safeTitle = String(hint).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        return previewLi + `
        <li class="wallregi_item wallregi_upload_image_item wallregi-pro-upload-placeholder" role="note" title="${safeTitle}"
            ondragover="event.preventDefault();" ondrop="event.preventDefault();"
            style="opacity:0.88;cursor:default;border-style:dashed;">
            <div class="wallregi_upload_label" style="display:block;text-align:center;padding:6px 4px 8px;">
                <figure class="wallregi_image_item wallregi_preview_container">
                    <div class="wallregi_icon">
                        <img src="${uploadIconUrl}" alt="" style="opacity:0.55;">
                    </div>
                </figure>
                <p class="wallregi-pro-upload-hint" style="font-size:11px;line-height:1.35;margin:6px 0 0;color:#555;">
                    ${safeHint} <a href="${loginUrl}" class="wallregi-pro-upload-login-link" style="font-weight:600;">${safeLink}</a>
                </p>
            </div>
        </li>`;
    }

    return previewLi + `
        <li class="wallregi_item wallregi_upload_image_item wallregi_drop_zone" title="Drop or Upload Your Image"
            ondragover="wallregiHandleDragOverEnter(this, event)"
            ondragenter="wallregiHandleDragOverEnter(this, event)"
            ondragleave="wallregiHandleDragLeaveOrDrop(this, event)"
            ondragend="wallregiHandleDragLeaveOrDrop(this, event)"
            ondrop="wallregiHandleFileDrop(this, event)">
            <label class="wallregi_upload_label">
                <figure class="wallregi_image_item wallregi_preview_container">
                    <div class="wallregi_icon">
                        <img src="${uploadIconUrl}" alt="cloud upload icon">
                    </div>
                </figure>
                <input onchange="wallregi_Handle_GiftCard_Image_Upload(this, event)" type="file" name="wallregi_upload_image" class="wallregi_upload_image" accept="image/*" aria-label="Upload custom gift card image">
            </label>
        </li>
    `;
}


/**
 * Hide recipient/sender fields in the cart edit modal when the line uses checkout address mode.
 *
 * @param {object} giftcardData Parsed data-giftcard object.
 */
function wallregiApplyEditModalCheckoutReceiverMode(giftcardData) {
    const src = giftcardData && giftcardData.checkout_receiver_source
        ? String(giftcardData.checkout_receiver_source).trim()
        : '';
    const $wrap = jQuery('.wallregi_edit_checkout_receiver_hidden_fields');
    const $note = jQuery('.wallregi_edit_checkout_receiver_notice');
    if (!$wrap.length) {
        return;
    }
    const isCheckout = src === 'billing' || src === 'shipping';
    const hints = (window.wallregi_ajax_object && wallregi_ajax_object.checkout_receiver_modal_notice) || {};
    if (isCheckout) {
        const msg = hints[src] || (src === 'billing'
            ? 'Recipient details are taken from your billing address at checkout and cannot be edited here.'
            : 'Recipient details are taken from your shipping address at checkout and cannot be edited here.');
        $note.text(msg).show();
        $wrap.hide();
    } else {
        $note.hide().text('');
        $wrap.show();
    }
}


// Handle Edit Gift Card button click
function wallregiHandleGiftcardEditButtonClick(data, event) {

    event.preventDefault();

    currentCartItemKey = jQuery(data).data('cart_item_key');
    const giftcardData = jQuery(data).data('giftcard');
    const displayPrice = jQuery(data).data('giftcard_price');
    const customPrices = jQuery(data).data('custom_prices');
    const manualPrice = jQuery(data).data('manual_price');

    // Inject gallery HTML (if present) so modal has product images to select
    const galleryImages = jQuery(data).data('gallery') || '[]';
    
    let $urls = '';
    try {
        const imageUrls = galleryImages;
        if (Array.isArray(imageUrls) && imageUrls.length > 0) {
            imageUrls.forEach((imgUrl, index) => {
                $urls += `
                    <li class="wallregi_item wallregi_item_${index + 1}" onclick="wallregiGiftCardImagePreview(this);">
                        <figure class="wallregi_image_item">
                            <img src="${imgUrl}" alt="Gallery Image">
                        </figure>
                    </li>
                `;
            });
            const proUploadEnabled = !!(window.wallregi_ajax_object && window.wallregi_ajax_object.pro_image_upload && window.wallregi_ajax_object.pro_image_upload.enabled === 'yes');
            if (proUploadEnabled) {
                const icon = (window.wallregi_ajax_object && window.wallregi_ajax_object.upload_icon_url) ? window.wallregi_ajax_object.upload_icon_url : '';
                $urls += wallregiBuildUploadTileHtml(icon);
            }
            jQuery('#edit_giftcard_gallery').html($urls);
        }
    } catch (e) {
        console.error('Failed to parse gallery images:', e);
    }

    
    const priceToCheck = giftcardData.giftcard_price;

    
    // does this price exist in your predefined list?
    const existsInCustom = Array.isArray(customPrices)
      && customPrices.includes(String(priceToCheck));


    // Reset price section
    const $priceList = jQuery('#wallregi_price_option_list');
    $priceList.empty();
    jQuery('.wallregi_custom_price_item').hide();
    jQuery('.wallregi_manual_price_item').hide();

    selectedGiftcardPrice = giftcardData.giftcard_price;

    // Render custom price options
    if (Array.isArray(customPrices)) {
        customPrices.forEach((price, index) => {
            const isActive = Number(price) === Number(giftcardData.giftcard_price) ? 'wallregi_selected' : '';
            const $btn = jQuery(`
                <li class="wallregi_item wallregi_item_${index} ${isActive}" onclick="wallregiSelectGiftcardPrice(this, '${price}')">
                   <button type="button" class="button price_btn wallregi_price_option_button">
                   ${price}
                </button>
                </li>
            `);
            $priceList.append($btn);
        });
        jQuery('.wallregi_custom_price_item').show();
        // Set active price value in edit_giftcard_price
            const $activeItem = jQuery('#wallregi_price_option_list').find('.wallregi_item.wallregi_selected');
            if ($activeItem.length > 0) {
                const activePrice = $activeItem.find('.price_btn').text().trim();
                jQuery('#edit_giftcard_price').text(activePrice);
            }
    }

    if (manualPrice === true) {
      jQuery('.wallregi_manual_price_item').show();
  
      // branch on that:
      if (!existsInCustom) {
        jQuery('.wallregi_edit_input').val(priceToCheck);
      } 

    }

    if (giftcardData.giftcard_heading) {
      jQuery('.edit_giftcard_heading_text').text(giftcardData.giftcard_heading);

    }


    // Fill form fields
    jQuery('#edit_receiver_name').val(giftcardData.receiver_name);
    jQuery('#edit_receiver_email').val(giftcardData.receiver_email);
    jQuery('#edit_giftcard_price').text(giftcardData.giftcard_price);
    jQuery('#edit_receiver_message').val(giftcardData.receiver_message);
    jQuery('#edit_sender_name').val(giftcardData.sender_name);
    jQuery('#edit_email_schedule').val(giftcardData.email_schedule);
    jQuery('#edit_giftcard_image_preview').attr('src', giftcardData.giftcard_image);

    if (typeof window.wallregiProMountEditModalGreetingPresets === 'function') {
        window.wallregiProMountEditModalGreetingPresets(giftcardData.greeting_presets || null);
    }

    wallregiApplyEditModalCheckoutReceiverMode(giftcardData);

    // Show modal
    jQuery('#wallregi_giftcard_edit_modal').fadeIn();
}




// Handle modal close
function wallregiCloseGiftcardModal() {
    jQuery('#wallregi_giftcard_edit_modal').fadeOut();

}



// Initialize all event handlers after DOM is ready
jQuery(document).ready(function () {
    const uploadIconUrl = (window.wallregi_ajax_object && window.wallregi_ajax_object.upload_icon_url) ? window.wallregi_ajax_object.upload_icon_url : '';
    wallregiCloseGiftcardModal();
    jQuery('.wallregi_edit_modal_close').on('click', function () {
        jQuery('#wallregi_giftcard_edit_modal').fadeOut();
    });

    // Checkout review rows can be re-rendered and inline onclick may be stripped.
    // Use delegated binding so edit works reliably on classic cart + checkout.
    jQuery(document).on('click', '.wodg_cart_item_edit_button', function (event) {
        
        event.preventDefault();

        currentCartItemKey = jQuery(this).data('cart_item_key');
        const giftcardData = jQuery(this).data('giftcard');
        const displayPrice = jQuery(this).data('giftcard_price');
        const customPrices = jQuery(this).data('custom_prices');
        const manualPrice = jQuery(this).data('manual_price');
        // Inject gallery HTML (if present) so modal has product images to select
        const galleryImages = jQuery(this).attr('data-gallery') || '[]';
        let $urls = '';
        
        try {
            const imageUrls = JSON.parse(galleryImages);
            
            if (Array.isArray(imageUrls) && imageUrls.length > 0) {
                imageUrls.forEach((imgUrl, index) => {
                    $urls += `
                        <li class="wallregi_item wallregi_item_${index + 1}" onclick="wallregiGiftCardImagePreview(this);">
                            <figure class="wallregi_image_item">
                                <img src="${imgUrl}" alt="Gallery Image">
                            </figure>
                        </li>
                    `;
                });

                const proUploadEnabled = !!(window.wallregi_ajax_object && window.wallregi_ajax_object.pro_image_upload && window.wallregi_ajax_object.pro_image_upload.enabled === 'yes');
                if (proUploadEnabled) {
                    $urls += wallregiBuildUploadTileHtml(uploadIconUrl);
                }

                jQuery('#edit_giftcard_gallery').html($urls);
            }
        } catch (e) {
            console.error('Failed to parse gallery images:', e);
        }
        const priceToCheck = giftcardData.giftcard_price;


        // does this price exist in your predefined list?
        const existsInCustom = Array.isArray(customPrices)
        && customPrices.includes(String(priceToCheck));
        
        // Reset price section
        const $priceList = jQuery('#wallregi_price_option_list');
        $priceList.empty();
        jQuery('.wallregi_custom_price_item').hide();
        jQuery('.wallregi_manual_price_item').hide();

        selectedGiftcardPrice = giftcardData.giftcard_price;

        // Render custom price options
        if (Array.isArray(customPrices) && customPrices.length > 0) {
            customPrices.forEach((price, index) => {
                const isActive = Number(price) === Number(giftcardData.giftcard_price) ? 'wallregi_selected' : '';
                const $btn = jQuery(`
                    <li class="wallregi_item wallregi_item_${index} ${isActive}" onclick="wallregiSelectGiftcardPrice(this, '${price}')">
                        <button type="button" class="button price_btn wallregi_price_option_button">
                            ${price}
                        </button>
                    </li>
                `);
                $priceList.append($btn);
            });
            jQuery('.wallregi_custom_price_item').show();
            // Set active price value in edit_giftcard_price
            const $activeItem = jQuery('#wallregi_price_option_list').find('.wallregi_item.wallregi_selected');
            if ($activeItem.length > 0) {
                const activePrice = $activeItem.find('.price_btn').text().trim();
                jQuery('#edit_giftcard_price').text(activePrice);
            }
        }

        if (manualPrice === true) {
            jQuery('.wallregi_manual_price_item').show();
        
            // branch on that:
            if (!existsInCustom) {
                jQuery('.wallregi_edit_input').val(priceToCheck);
            
            } 
        }

        if (giftcardData.giftcard_heading) {
            jQuery('.edit_giftcard_heading_text').text(giftcardData.giftcard_heading);
        }



        // Fill form fields
        jQuery('#edit_receiver_name').val(giftcardData.receiver_name);
        jQuery('#edit_receiver_email').val(giftcardData.receiver_email);
        jQuery('#edit_giftcard_price').text(giftcardData.giftcard_price);
        jQuery('#edit_receiver_message').val(giftcardData.receiver_message);
        jQuery('#edit_sender_name').val(giftcardData.sender_name);
        jQuery('#edit_email_schedule').val(giftcardData.email_schedule);
        jQuery('#edit_giftcard_image_preview').attr('src', giftcardData.giftcard_image);

        if (typeof window.wallregiProMountEditModalGreetingPresets === 'function') {
            window.wallregiProMountEditModalGreetingPresets(giftcardData.greeting_presets || null);
        }

        wallregiApplyEditModalCheckoutReceiverMode(giftcardData);

        // Show modal
        jQuery('#wallregi_giftcard_edit_modal').fadeIn();
    });

    // Handle form submission
    jQuery('#wallregi_edit_modal_form').on('submit', wallregiHandleUpdateGiftcardFormDataSubmit);


});



// Utility functions for price selection
function wallregiSelectGiftcardPrice(element, price) {
    selectedGiftcardPrice = price;
    jQuery('.wallregi_price_option_button').parent().removeClass('wallregi_selected');
    jQuery(element).addClass('wallregi_selected');

    // Update the edit_giftcard_price with the selected price
    jQuery('#edit_giftcard_price').text(price);

    // Clear manual price field if any
    jQuery('.wallregi_cprice_input_field').val('');
}

function wallregiEditGiftCardManualPriceEnable(input) {
    selectedGiftcardPrice = jQuery(input).val();
    jQuery('.wallregi_price_option_button').parent().removeClass('wallregi_selected');
}

function wallregiEditGiftCardManualPriceFocusOut(input) {
    const price = jQuery(input).val();
    if (price) {
        selectedGiftcardPrice = price;
    }
}

function wallregiEditGiftCardManualPriceKeyUp(input) {
    const price = jQuery(input).val();
    selectedGiftcardPrice = price;
}

/**
 * Resolve the price to save (manual field, selected chip, or displayed value).
 */
function wallregiResolveEditModalGiftcardPrice() {
    const manual = jQuery('.wallregi_cprice_input_field').val();
    if (manual !== null && manual !== undefined && String(manual).trim() !== '') {
        return String(manual).trim().replace(/[^0-9.,-]/g, '').replace(/,/g, '');
    }
    if (selectedGiftcardPrice !== null && selectedGiftcardPrice !== undefined && String(selectedGiftcardPrice).trim() !== '') {
        return String(selectedGiftcardPrice).trim();
    }
    return jQuery('#edit_giftcard_price').text().trim().replace(/[^0-9.,-]/g, '').replace(/,/g, '');
}


/*================================
* CART PAGE EDIT GIFTCARD FORM DATA END
*==========================================*/


// Reusable submit handler function
function wallregiHandleUpdateGiftcardFormDataSubmit(event) {
    // Block Cart uses Store API flow in blocks-integration.js.
    // Skip classic AJAX submit to avoid duplicate requests/reloads.
    if (window.wallregiCurrentBlockCartItemKey) {
        return;
    }

    event.preventDefault();

    const form = jQuery('#wallregi_edit_modal_form');
    const submitBtn = form.find('.submit_btn');
    const cartItemthumbUrl = jQuery('#edit_giftcard_gallery .wallregi_item.wallregi_active img').attr('src')
        || jQuery('#edit_giftcard_image_preview').attr('src');
    

    // Disable the button and show loading text/spinner
    submitBtn.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0 5px 0 0;"></span> Updating...');

    const data = {
        action: 'wallregi_update_giftcard_data',
        _wallreginonce: wallregi_ajax_object.nonce,
        cart_item_key: currentCartItemKey,
        receiver_name: jQuery('#edit_receiver_name').val(),
        receiver_email: jQuery('#edit_receiver_email').val(),
        receiver_message: jQuery('#edit_receiver_message').val(),
        sender_name: jQuery('#edit_sender_name').val(),
        email_schedule: jQuery('#edit_email_schedule').val(),
        thumb_image_url:cartItemthumbUrl,
        giftcard_price: wallregiResolveEditModalGiftcardPrice()
    };

    jQuery.ajax({
        type: 'POST',
        url: wallregi_ajax_object.ajax_url,
        data: data,
        beforeSend: function () {
            // Optional: show loading spinner
        },
        success: function (response) {
            if (response.success) {
                if (jQuery('form.checkout').length) {
                    jQuery('#wallregi_giftcard_edit_modal').fadeOut();
                    jQuery(document.body).trigger('update_checkout');
                } else if (jQuery('.woocommerce-cart-form').length) {
                    jQuery('#wallregi_giftcard_edit_modal').fadeOut();
                    jQuery(document.body).trigger('wc_fragment_refresh');
                } else {
                    location.reload();
                }
            } else {
                alert(response.data?.message || 'Something went wrong!');
            }
        },
        error: function () {
            alert('AJAX request failed!');
        },
        complete: function () {
            // Re-enable the button and restore original text
            submitBtn.prop('disabled', false).text('Update');
        }
    });
}



