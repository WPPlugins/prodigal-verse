/**
 * Block editor integration (FR-3.1..3.3): an "Insert Bible Verse"
 * rich-text toolbar button. With text selected, the modal wraps it in
 * the canonical [prodigal_verse] shortcode; with no selection it inserts a
 * self-closing shortcode using the reference as anchor text. Storage
 * format is the shortcode (AD-5), so content stays portable.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.richText || !wp.element) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var data = window.pvEditorData || { versions: [], defaultVersion: 'web' };

	function VerseModal(props) {
		var refState = useState('');
		var ref = refState[0];
		var setRef = refState[1];
		var versionState = useState('');
		var version = versionState[0];
		var setVersion = versionState[1];
		var previewState = useState(null);
		var preview = previewState[0];
		var setPreview = previewState[1];
		var errorState = useState('');
		var error = errorState[0];
		var setError = errorState[1];
		var timerState = useState(0);
		/* Anchor text is only asked for when the author selected nothing:
		   with a selection, the selected words become the link. Empty
		   means "use the reference itself". */
		var anchorState = useState('');
		var anchor = anchorState[0];
		var setAnchor = anchorState[1];

		function fetchPreview(nextRef, nextVersion) {
			window.clearTimeout(timerState[0]);
			if (!nextRef.trim()) {
				setPreview(null);
				setError('');
				return;
			}
			timerState[1](window.setTimeout(function () {
				wp.apiFetch({
					path: '/prodigal-verse/v1/preview?ref=' + encodeURIComponent(nextRef)
						+ (nextVersion ? '&version=' + encodeURIComponent(nextVersion) : '')
				}).then(function (res) {
					setPreview(res);
					setError('');
				}).catch(function (err) {
					setPreview(null);
					setError((err && err.message) || __('That reference could not be understood.', 'prodigal-verse'));
				});
			}, 250));
		}

		var options = [ { value: '', label: __('Site default', 'prodigal-verse') } ]
			.concat(data.versions.map(function (v) {
				return { value: v.id, label: v.name + ' (' + v.abbr + ')' };
			}));

		return el(wp.components.Modal, {
			title: __('Insert Bible Verse', 'prodigal-verse'),
			onRequestClose: props.onClose
		},
			el(wp.components.TextControl, {
				label: __('Reference', 'prodigal-verse'),
				placeholder: __('e.g. John 3:16 or Rom 5:8; Eph 2:8-9', 'prodigal-verse'),
				value: ref,
				onChange: function (v) { setRef(v); fetchPreview(v, version); },
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true
			}),
			el(wp.components.SelectControl, {
				label: __('Translation', 'prodigal-verse'),
				value: version,
				options: options,
				onChange: function (v) { setVersion(v); fetchPreview(ref, v); },
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true
			}),
			props.hasSelection ? null : el(wp.components.TextControl, {
				label: __('Link text', 'prodigal-verse'),
				placeholder: ref.trim() || __('The reference itself', 'prodigal-verse'),
				help: __('The words readers will see and hover. Leave empty to show the reference.', 'prodigal-verse'),
				value: anchor,
				onChange: setAnchor,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true
			}),
			error ? el('p', { style: { color: '#b32d2e' } }, error) : null,
			preview ? el('div', {
				style: { background: '#f6f7f7', padding: '0.75em 1em', borderRadius: '4px', margin: '1em 0' }
			},
				preview.passages.map(function (p, i) {
					return el('p', { key: i },
						el('strong', null, p.display + ' (' + p.abbr + ') '),
						p.text.length > 300 ? p.text.slice(0, 300) + '…' : p.text
					);
				})
			) : null,
			el(wp.components.Flex, { justify: 'flex-end' },
				el(wp.components.Button, { variant: 'tertiary', onClick: props.onClose },
					__('Cancel', 'prodigal-verse')),
				el(wp.components.Button, {
					variant: 'primary',
					disabled: !preview,
					onClick: function () {
						props.onInsert(ref.trim(), version, anchor.trim());
						props.onClose();
					}
				}, __('Insert', 'prodigal-verse'))
			)
		);
	}

	function shortcodeFor(ref, version, anchorText) {
		var attrs = 'ref="' + ref + '"' + (version ? ' version="' + version + '"' : '');
		if (anchorText) {
			return '[prodigal_verse ' + attrs + ']' + anchorText + '[/prodigal_verse]';
		}
		return '[prodigal_verse ' + attrs + ']';
	}

	wp.richText.registerFormatType('prodigal-verse/verse', {
		title: __('Insert Bible Verse', 'prodigal-verse'),
		tagName: 'span',
		className: 'pv-editor-verse',
		edit: function (props) {
			var openState = useState(false);
			var isOpen = openState[0];
			var setOpen = openState[1];

			/* Captured when the button is clicked, not when Insert is:
			   the selection can be lost while the modal has focus. */
			var selectionState = useState('');
			var selection = selectionState[0];
			var setSelection = selectionState[1];

			function currentSelection() {
				try {
					return wp.richText.getTextContent(wp.richText.slice(props.value));
				} catch (e) {
					return '';
				}
			}

			return el(wp.element.Fragment, null,
				el(wp.blockEditor.RichTextToolbarButton, {
					icon: 'book-alt',
					title: __('Insert Bible Verse', 'prodigal-verse'),
					onClick: function () {
						setSelection(currentSelection());
						setOpen(true);
					}
				}),
				isOpen ? el(VerseModal, {
					hasSelection: !!selection,
					onClose: function () { setOpen(false); },
					onInsert: function (ref, version, anchorText) {
						/* Precedence: the author's selection, then the link
						   text they typed, then the reference itself. */
						var text = shortcodeFor(ref, version, selection || anchorText);
						props.onChange(wp.richText.insert(
							props.value,
							wp.richText.create({ text: text })
						));
					}
				}) : null
			);
		}
	});
})(window.wp);
