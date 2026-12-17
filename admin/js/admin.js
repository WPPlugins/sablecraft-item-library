/* global itemlibAdmin, jQuery */
(function ($) {
	'use strict';

	var strings = itemlibAdmin.strings || {};

	// Toggle assign panel.
	$(document).on('click', '.itemlib-assign-item', function (e) {
		e.preventDefault();
		var cid = $(this).data('checkout-id');
		$('.itemlib-assign-panel[data-checkout-id="' + cid + '"]').toggle();
	});

	// Pick a suggestion.
	$(document).on('click', '.itemlib-pick-suggestion', function (e) {
		e.preventDefault();
		var $li     = $(this).closest('li').closest('.itemlib-assign-panel');
		var cid     = $li.data('checkout-id');
		var itemId  = $(this).data('item-id');
		var title   = $(this).text().trim();
		assignItem(cid, itemId, title);
	});

	// Pick a search result.
	$(document).on('click', '.itemlib-search-result-link', function (e) {
		e.preventDefault();
		var $panel  = $(this).closest('.itemlib-assign-panel');
		var cid     = $panel.data('checkout-id');
		var itemId  = $(this).data('item-id');
		var title   = $(this).text().trim();
		assignItem(cid, itemId, title);
	});

	function assignItem(checkoutId, itemId, title) {
		$.post(itemlibAdmin.ajaxUrl, {
			action:      'itemlib_admin_assign_item',
			nonce:       itemlibAdmin.nonce,
			checkout_id: checkoutId,
			item_id:     itemId
		}, function (resp) {
			if (resp.success) {
				var $row = $('[data-checkout-id="' + checkoutId + '"]').closest('tr');
				// Update the hidden item_id field so the status update form sends it.
				$row.find('.itemlib-selected-item-id').val(itemId);
				// Update display (text only — never inject HTML from the response).
				$row.find('.itemlib-assign-panel')
					.before($('<strong>').text(resp.data.item_title || title), ' ')
					.hide();
				$row.find('.itemlib-assign-item').hide();
			}
		});
	}

	// ----------------------------------------------------------------
	// Admin notes modal
	// ----------------------------------------------------------------
	var $notesModal     = $('#itemlib-notes-modal');
	var currentNotesCid = 0;

	$(document).on('click', '.itemlib-notes-edit', function (e) {
		e.preventDefault();
		currentNotesCid = $(this).data('checkout-id');
		$('#itemlib-notes-textarea').val($(this).data('notes') || '');
		$notesModal.show();
		$('#itemlib-notes-textarea').trigger('focus');
	});

	$('#itemlib-notes-cancel').on('click', function () {
		$notesModal.hide();
	});

	$(document).on('click', '.itemlib-modal-overlay', function (e) {
		if ($(e.target).hasClass('itemlib-modal-overlay')) {
			$notesModal.hide();
		}
	});

	$('#itemlib-notes-save').on('click', function () {
		var $btn   = $(this).prop('disabled', true);
		var notes  = $('#itemlib-notes-textarea').val();
		$.post(itemlibAdmin.ajaxUrl, {
			action:       'itemlib_admin_save_notes',
			nonce:        itemlibAdmin.nonce,
			checkout_id:  currentNotesCid,
			admin_notes:  notes
		}, function (resp) {
			$btn.prop('disabled', false);
			if (resp.success) {
				var preview = notes.length > 50 ? notes.substring(0, 50) + '…' : notes;
				var $link   = $('.itemlib-notes-edit[data-checkout-id="' + currentNotesCid + '"]');
				$link.data('notes', notes);
				if (preview) {
					$link.text(preview);
				} else {
					$link.empty().append($('<span class="itemlib-notes-add">').text('+ ' + (strings.addNote || 'Add note')));
				}
				$notesModal.hide();
			}
		}).fail(function () {
			$btn.prop('disabled', false);
		});
	});

	// Live search for items.
	var searchTimer;
	$(document).on('input', '.itemlib-item-search', function () {
		var $input  = $(this);
		var $panel  = $input.closest('.itemlib-assign-panel');
		var $list   = $panel.find('.itemlib-search-results');
		clearTimeout(searchTimer);
		var q = $input.val().trim();
		if (q.length < 2) { $list.empty(); return; }
		searchTimer = setTimeout(function () {
			$.get(itemlibAdmin.ajaxUrl, {
				action: 'itemlib_admin_search_items',
				nonce:  itemlibAdmin.nonce,
				q:      q
			}, function (resp) {
				$list.empty();
				if (resp.success && resp.data.length) {
					$.each(resp.data, function (i, item) {
						$list.append(
							$('<li>').append(
								$('<a href="#" class="itemlib-search-result-link">')
									.attr('data-item-id', item.id)
									.text(item.text)
							)
						);
					});
				} else {
					$list.append($('<li>').append($('<em>').text(strings.noResults || 'No results')));
				}
			});
		}, 300);
	});

	// ----------------------------------------------------------------
	// Settings → General: return shipping product picker (selectWoo/select2).
	// ----------------------------------------------------------------
	$(function () {
		var $product = $('#return_shipping_product_id');
		if (!$product.length) {
			return;
		}
		var picker = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : null);
		if (!picker) {
			return;
		}
		$product[picker]({
			width: '100%',
			placeholder: strings.productPlaceholder || '',
			allowClear: true,
			minimumInputLength: 0,
			ajax: {
				url: itemlibAdmin.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				delay: 300,
				data: function (params) {
					return {
						action: 'itemlib_admin_search_products',
						nonce:  itemlibAdmin.nonce,
						q:      params.term || ''
					};
				},
				processResults: function (response) {
					return { results: response.success ? response.data : [] };
				},
				cache: true
			}
		});
	});

	// ----------------------------------------------------------------
	// Settings → Emails: send a test email.
	// ----------------------------------------------------------------
	$(document).on('click', '#itemlib_test_email_btn', function () {
		var $btn    = $(this);
		var $status = $('#itemlib_test_email_status');
		var to      = $('#itemlib_test_email_to').val().trim();
		if (!to) {
			$status.text(strings.enterEmail).css('color', '#c62828');
			return;
		}
		$btn.prop('disabled', true).text(strings.sending);
		$status.text('').css('color', '');
		$.post(itemlibAdmin.ajaxUrl, {
			action:    'itemlib_send_test_email',
			nonce:     itemlibAdmin.nonce,
			email_key: $('#itemlib_test_email_type').val(),
			to:        to
		}, function (response) {
			$btn.prop('disabled', false).text(strings.sendTest);
			if (response.success) {
				$status.text(response.data.message).css('color', '#2e7d32');
			} else {
				$status.text(response.data || strings.sendFailed).css('color', '#c62828');
			}
		}).fail(function () {
			$btn.prop('disabled', false).text(strings.sendTest);
			$status.text(strings.requestFailed).css('color', '#c62828');
		});
	});

}(jQuery));
