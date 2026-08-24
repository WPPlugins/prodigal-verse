/**
 * Classic editor (TinyMCE) integration (FR-3.6): same insert flow as
 * the block editor, same REST preview, same shortcode output.
 */
(function () {
	'use strict';

	if (typeof window.tinymce === 'undefined') {
		return;
	}
	var data = window.pvEditorData || { versions: [], defaultVersion: 'web', restUrl: '', nonce: '' };
	var PREVIEW_ID = 'pv-mce-preview';

	/**
	 * Fills the preview pane. Verse text is written as text nodes, never
	 * as HTML, so nothing in the data can inject markup into the dialog.
	 *
	 * @param {Array|null} passages Resolved passages, or null.
	 * @param {string}     message  Error text when there are none.
	 */
	function setPreview(passages, message) {
		var node = document.getElementById(PREVIEW_ID);
		if (!node) {
			return;
		}
		node.textContent = '';
		/* Belt and braces: TinyMCE re-applies its own container styles on
		   some redraws, and nowrap inherits into our box. */
		node.style.whiteSpace = 'normal';
		if (!passages || !passages.length) {
			node.textContent = message || '';
			node.style.color = message ? '#b32d2e' : '';
			return;
		}
		node.style.color = '';
		passages.forEach(function (p) {
			var line = document.createElement('div');
			var ref = document.createElement('strong');
			ref.textContent = p.display + ' (' + p.abbr + ') ';
			line.appendChild(ref);
			line.appendChild(document.createTextNode(p.text));
			/* TinyMCE styles descendants of its dialogs as nowrap, so the
			   value has to be set on each line, not just inherited. */
			line.style.whiteSpace = 'normal';
			line.style.overflowWrap = 'break-word';
			line.style.marginBottom = '.4em';
			node.appendChild(line);
		});
	}

	window.tinymce.PluginManager.add('prodigal_verse', function (editor) {
		function preview(ref, version, cb) {
			var url = data.restUrl + 'prodigal-verse/v1/preview?ref=' + encodeURIComponent(ref)
				+ (version ? '&version=' + encodeURIComponent(version) : '');
			window.fetch(url, { headers: { 'X-WP-Nonce': data.nonce }, credentials: 'same-origin' })
				.then(function (r) { return r.json().then(function (j) { cb(r.ok ? j : null, j); }); })
				.catch(function () { cb(null, null); });
		}

		editor.addButton('prodigal_verse', {
			text: 'Bible Verse',
			tooltip: 'Insert Bible Verse',
			icon: false,
			onclick: function () {
				var selected = editor.selection.getContent({ format: 'text' });
				var versionItems = [ { text: 'Site default', value: '' } ];
				data.versions.forEach(function (v) {
					versionItems.push({ text: v.name + ' (' + v.abbr + ')', value: v.id });
				});

				var body = [
					{ type: 'textbox', name: 'ref', label: 'Reference', placeholder: 'e.g. John 3:16' },
					{ type: 'listbox', name: 'version', label: 'Translation', values: versionItems }
				];
				// Only ask for link text when nothing was selected; with a
				// selection those words are the link.
				if (!selected) {
					body.push({
						type: 'textbox',
						name: 'anchor',
						label: 'Link text',
						placeholder: 'Leave empty to show the reference'
					});
				}
				// A TinyMCE 'label' renders one unwrapped line, so a verse
				// runs off the edge of the dialog — very visible in
				// Elementor's narrow panel. A container we style ourselves
				// wraps and scrolls instead. white-space must be set
				// explicitly: TinyMCE's dialog body is nowrap and that
				// inherits straight through.
				body.push({
					type: 'container',
					html: '<div id="' + PREVIEW_ID + '" style="'
						+ 'box-sizing:border-box;width:100%;max-width:100%;'
						+ 'max-height:120px;overflow-y:auto;overflow-x:hidden;'
						+ 'padding:8px 10px;margin-top:4px;'
						+ 'background:#f6f7f7;border-radius:3px;'
						+ 'font-size:12px;line-height:1.5;'
						+ 'white-space:normal;'
						+ 'overflow-wrap:break-word;word-wrap:break-word;'
						+ '"></div>'
				});

				editor.windowManager.open({
					title: 'Insert Bible Verse',
					width: 460,
					height: selected ? 260 : 300,
					body: body,
					onchange: function () {
						var params = this.toJSON();
						if (!params.ref) {
							setPreview(null, '');
							return;
						}
						preview(params.ref, params.version, function (ok, body) {
							if (ok) {
								setPreview(ok.passages, '');
							} else {
								setPreview(null, (body && body.message) || 'Reference not recognized.');
							}
						});
					},
					onsubmit: function (e) {
						var ref = (e.data.ref || '').trim();
						if (!ref) {
							return;
						}
						var attrs = 'ref="' + ref + '"' + (e.data.version ? ' version="' + e.data.version + '"' : '');
						// Selection wins, then typed link text, then the
						// reference itself (self-closing form).
						var anchor = selected || (e.data.anchor || '').trim();
						editor.insertContent(
							anchor
								? '[prodigal_verse ' + attrs + ']' + anchor + '[/prodigal_verse]'
								: '[prodigal_verse ' + attrs + ']'
						);
					}
				});
			}
		});
	});
})();
