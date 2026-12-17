/* global itemlibPublic, jQuery */
(function ($) {
	'use strict';

	// Nonce is not embedded in the page (would be cached).
	// It arrives with the render response and is stored here.
	var nonce = '';

	// ----------------------------------------------------------------
	// Boot: render library content via AJAX to bypass page cache
	// ----------------------------------------------------------------
	$(document).ready(function () {
		if ($('.itemlib-library-root').length) {
			renderLibrary();
		}
	});

	function renderLibrary() {
		$.post(itemlibPublic.ajaxUrl, {
			action:   'itemlib_render_library',
			page_url: window.location.href
		}, function (resp) {
			if (resp.success) {
				nonce = resp.data.nonce;
				$('.itemlib-library-root').replaceWith(resp.data.html);
			}
		});
	}

	// ----------------------------------------------------------------
	// Feedback
	// ----------------------------------------------------------------
	function showFeedback(message, type) {
		var $fb = $('.itemlib-request-feedback');
		$fb.removeClass('itemlib-notice--success itemlib-notice--error')
		   .addClass('itemlib-notice itemlib-notice--' + type)
		   .text(message)
		   .show();
		$('html, body').animate({ scrollTop: $fb.offset().top - 80 }, 400);
	}

	// ----------------------------------------------------------------
	// Checkout request
	// ----------------------------------------------------------------
	function submitRequest($btn, itemId) {
		var originalText = $btn.text();
		$btn.prop('disabled', true).text(itemlibPublic.strings.requesting);

		$.post(itemlibPublic.ajaxUrl, {
			action:  'itemlib_request_checkout',
			nonce:   nonce,
			item_id: itemId
		}, function (resp) {
			if (resp.success) {
				showFeedback(resp.data.message, 'success');

				if (itemId > 0) {
					$btn.closest('.itemlib-item-card').fadeOut(400);
				} else {
					$btn.prop('disabled', true).text(itemlibPublic.strings.requested);
				}

				if (!resp.data.can_request_more) {
					$('.itemlib-request-item, .itemlib-request-mystery').prop('disabled', true);
					if (resp.data.limit_message) {
						showFeedback(resp.data.message + ' ' + resp.data.limit_message, 'success');
					}
				}

				refreshMyCheckouts();
			} else {
				showFeedback(resp.data.message || itemlibPublic.strings.error, 'error');
				$btn.prop('disabled', false).text(originalText);
			}
		}).fail(function () {
			showFeedback(itemlibPublic.strings.error, 'error');
			$btn.prop('disabled', false).text(originalText);
		});
	}

	// ----------------------------------------------------------------
	// Refresh My Kits section
	// ----------------------------------------------------------------
	function refreshMyCheckouts() {
		$.get(itemlibPublic.ajaxUrl, {
			action: 'itemlib_get_my_checkouts',
			nonce:  nonce
		}, function (resp) {
			if (resp.success) {
				$('.itemlib-my-checkouts').replaceWith(resp.data.html);
			}
		});
	}

	// ----------------------------------------------------------------
	// Return label request
	// ----------------------------------------------------------------
	function getActiveNonce() {
		return nonce || (itemlibPublic.staticNonce || '');
	}

	$(document).on('click', '.itemlib-return-btn', function () {
		var $btn       = $(this);
		var checkoutId = $btn.data('checkout-id');
		var origText   = $btn.text();

		$btn.prop('disabled', true).text(itemlibPublic.strings.returning);

		$.post(itemlibPublic.ajaxUrl, {
			action:      'itemlib_request_return_label',
			nonce:       getActiveNonce(),
			checkout_id: checkoutId
		}, function (resp) {
			if (resp.success) {
				var $table = $btn.closest('table');
				$btn.closest('tr').find('.itemlib-status')
					.removeClass()
					.addClass('itemlib-status itemlib-status--return_requested')
					.text(itemlibPublic.strings.returnRequested);
				$btn.remove();

				if ($('.itemlib-request-feedback').length) {
					showFeedback(resp.data.message, 'success');
				} else {
					var $notice = $('<p class="woocommerce-message woocommerce-message--info itemlib-return-notice"></p>').text(resp.data.message);
					$table.before($notice);
				}
			} else {
				$btn.prop('disabled', false).text(origText);
				var errMsg = (resp.data && resp.data.message) ? resp.data.message : itemlibPublic.strings.error;
				alert(errMsg);
			}
		}).fail(function () {
			$btn.prop('disabled', false).text(origText);
		});
	});

	// ----------------------------------------------------------------
	// Item description modal
	// ----------------------------------------------------------------
	$(document).on('click', '.itemlib-read-more', function (e) {
		e.preventDefault();
		var itemId  = $(this).data('item-id');
		var content = $('#itemlib-fullcontent-' + itemId).html();
		var $modal  = $('#itemlib-desc-modal');
		$modal.find('.itemlib-desc-modal-content').html(content);
		$modal.show();
		$modal.find('.itemlib-desc-modal-close').focus();
	});

	$(document).on('click', '.itemlib-desc-modal-close', function () {
		$('#itemlib-desc-modal').hide();
	});

	$(document).on('click', '.itemlib-desc-modal-overlay', function (e) {
		if ($(e.target).hasClass('itemlib-desc-modal-overlay')) {
			$('#itemlib-desc-modal').hide();
		}
	});

	$(document).on('keydown', function (e) {
		if (e.key === 'Escape') {
			$('#itemlib-desc-modal').hide();
		}
	});

	// ----------------------------------------------------------------
	// Event bindings (delegated — content is injected after page load)
	// ----------------------------------------------------------------
	$(document).on('click', '.itemlib-request-item', function () {
		submitRequest($(this), $(this).data('item-id'));
	});

	$(document).on('click', '.itemlib-request-mystery', function () {
		submitRequest($(this), 0);
	});

}(jQuery));
