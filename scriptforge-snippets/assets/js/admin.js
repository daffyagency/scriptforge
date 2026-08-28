/* global jQuery, wp, ScriptForgeAdmin */
(function ($) {
	'use strict';

	function editorSettings(type) {
		var mime = 'text/html';
		if (type === 'css') { mime = 'text/css'; }
		if (type === 'js') { mime = 'text/javascript'; }
		if (type === 'php') { mime = 'application/x-httpd-php-open'; }
		if (type === 'universal') { mime = 'application/x-httpd-php'; }
		if (type === 'text') { mime = 'text/x-markdown'; }
		return { codemirror: { mode: mime, indentUnit: 2, tabSize: 2, lineNumbers: true } };
	}

	function setupEditors() {
		if (!window.wp || !wp.codeEditor || !wp.codeEditor.initialize) { return; }
		var type = $('.scriptforge-code-type').val() || 'html';
		$('.scriptforge-code-editor').each(function () {
			if ($(this).data('sf-editor')) { return; }
			try {
				var instance = wp.codeEditor.initialize(this.id, editorSettings(type));
				$(this).data('sf-editor', instance);
			} catch (e) { /* Plain textarea is a usable fallback. */ }
		});
	}

	function conditionRow(groupIndex, rowIndex) {
		var prefix = 'conditions[' + groupIndex + '][' + rowIndex + ']';
		return '<div class="scriptforge-condition-row">' +
			'<select name="' + prefix + '[option]" class="scriptforge-condition-option">' +
			'<option value="logged_in">User is logged in</option><option value="user_role">User role</option><option value="page_type">Type of page</option><option value="post_type">Post type</option><option value="post_id">Post or page ID</option><option value="page_template">Page template</option><option value="post_author">Post author ID</option><option value="post_meta">Post meta value</option><option value="user_meta">User meta value</option><option value="referrer">Referrer URL</option><option value="page_url">Page URL</option><option value="taxonomy">Taxonomy archive</option><option value="taxonomy_term">Taxonomy term ID</option><option value="device_type">Device type</option><option value="weekday">Weekday</option><option value="date_is">Date</option>' +
			'</select><select name="' + prefix + '[relation]"><option value="is">is</option><option value="is_not">is not</option><option value="contains">contains</option><option value="not_contains">does not contain</option></select><input name="' + prefix + '[value]" placeholder="Value"><button type="button" class="button-link-delete scriptforge-remove-condition">×</button></div>';
	}

	function clickRow(index) {
		return '<div class="scriptforge-repeater-row"><input name="pixels[click_tracking][' + index + '][selector]" placeholder=".cta-button"><input name="pixels[click_tracking][' + index + '][event]" placeholder="signup_click"><button type="button" class="button-link-delete scriptforge-remove-row">Remove</button></div>';
	}

	function previewCss() {
		var frame = document.getElementById('scriptforge-preview-frame');
		var editor = document.querySelector('.scriptforge-preview-editor');
		if (!frame || !editor) { return; }
		function apply() {
			try {
				var doc = frame.contentDocument || frame.contentWindow.document;
				var style = doc.getElementById('scriptforge-live-preview-style');
				if (!style) { style = doc.createElement('style'); style.id = 'scriptforge-live-preview-style'; doc.head.appendChild(style); }
				style.textContent = editor.value;
			} catch (e) { /* Cross-origin framing simply leaves the public preview unchanged. */ }
		}
		frame.addEventListener('load', apply);
		editor.addEventListener('input', apply);
	}

	$(function () {
		setupEditors();
		previewCss();

		$(document).on('change', '.scriptforge-code-type', function () {
			$('.scriptforge-code-editor').each(function () {
				var instance = $(this).data('sf-editor');
				if (instance && instance.codemirror) { instance.codemirror.setOption('mode', editorSettings($(this).val()).codemirror.mode); }
			});
		});

		$(document).on('click', '.scriptforge-copy', function () {
			var input = $(this).siblings('input').get(0);
			if (!input) { return; }
			input.select();
			try { document.execCommand('copy'); $(this).text((window.ScriptForgeAdmin && ScriptForgeAdmin.copied) || 'Copied.'); } catch (e) { /* Browser leaves selected text for manual copy. */ }
		});

		$(document).on('change', '.scriptforge-check-all', function () { $(this).closest('form').find('input[name="snippet_ids[]"]').prop('checked', this.checked); });
		$(document).on('click', 'a.button-link-delete', function (event) { if ($(this).closest('.scriptforge-list').length && !window.confirm((window.ScriptForgeAdmin && ScriptForgeAdmin.confirmDelete) || 'Are you sure?')) { event.preventDefault(); } });

		$(document).on('click', '.scriptforge-add-condition', function () {
			var group = $(this).closest('.scriptforge-condition-group');
			var groupIndex = group.index();
			var rowIndex = group.find('.scriptforge-condition-row').length;
			group.find('.scriptforge-condition-rows').append(conditionRow(groupIndex, rowIndex));
		});
		$(document).on('click', '.scriptforge-add-group', function () {
			var holder = $('#scriptforge-condition-groups');
			var index = holder.find('.scriptforge-condition-group').length;
			holder.append('<div class="scriptforge-condition-group"><div class="scriptforge-condition-rows">' + conditionRow(index, 0) + '</div><button type="button" class="button scriptforge-add-condition">Add AND rule</button> <button type="button" class="button-link-delete scriptforge-remove-group">Remove group</button></div>');
		});
		$(document).on('click', '.scriptforge-remove-condition', function () { $(this).closest('.scriptforge-condition-row').remove(); });
		$(document).on('click', '.scriptforge-remove-group', function () { $(this).closest('.scriptforge-condition-group').remove(); });
		$(document).on('click', '.scriptforge-add-click-event', function () { var holder = $('#scriptforge-click-events'); holder.append(clickRow(holder.find('.scriptforge-repeater-row').length)); });
		$(document).on('click', '.scriptforge-remove-row', function () { $(this).closest('.scriptforge-repeater-row').remove(); });
		$(document).on('click', '.scriptforge-insert-smart-tag', function () {
			var textarea = document.getElementById('scriptforge_code');
			if (!textarea) { return; }
			var tag = window.prompt('Enter a smart tag, for example {site_url} or {attr:campaign}:', '{site_url}');
			if (!tag) { return; }
			var start = textarea.selectionStart || 0;
			textarea.value = textarea.value.slice(0, start) + tag + textarea.value.slice(textarea.selectionEnd || start);
			$(textarea).trigger('change');
		});
	});
}(jQuery));
