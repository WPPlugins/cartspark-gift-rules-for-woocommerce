/* CartSpark Gift Rules – admin offer rows */
jQuery(function ($) {
	var $body = $('#csgift-rules-body');
	var template = $('#csgift-rule-template').html();

	// Show only the fields that belong to the chosen condition.
	function toggleConditions($row) {
		var trigger = $row.find('.csgift-trigger').val();
		$row.find('.csgift-cond').each(function () {
			$(this).toggle($(this).hasClass('csgift-cond-' + trigger));
		});
	}

	function addRow() {
		var index = 'n' + Date.now();
		var $row = $(template.split('{{i}}').join(index));
		$body.append($row);
		$(document.body).trigger('wc-enhanced-select-init');
		toggleConditions($row);
	}

	$('#csgift-add-rule').on('click', addRow);

	$body.on('change', '.csgift-trigger', function () {
		toggleConditions($(this).closest('tr'));
	});

	$body.on('click', '.csgift-remove-rule', function () {
		$(this).closest('tr').remove();
	});

	$body.children('tr').each(function () {
		toggleConditions($(this));
	});

	// Start with one empty row so the owner sees what to fill in.
	if (!$body.children('tr').length) {
		addRow();
	}
});
