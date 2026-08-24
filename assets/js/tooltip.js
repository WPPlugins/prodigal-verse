/**
 * Prodigal Verse tooltip. Vanilla JS, zero dependencies, zero network.
 *
 * One tooltip element, appended to document.body so ancestor
 * overflow/transform can never clip it (FR-6.4). Verse data comes from
 * the single #pv-data JSON island (FR-4.3). All verse text is inserted
 * as DOM text nodes, never HTML.
 *
 * WCAG 2.1 SC 1.4.13: dismissible (Escape), hoverable (pointer can
 * travel into the panel — the close timer is shared and cancelled on
 * tooltip mouseenter), persistent (stays until dismissed).
 */
(function () {
	'use strict';

	var island = document.getElementById('pv-data');
	if (!island) {
		return;
	}
	var data;
	try {
		data = JSON.parse(island.textContent);
	} catch (e) {
		return;
	}
	var config = data.config || {};
	var i18n = config.i18n || {};

	var OPEN_DELAY = 150;   /* FR-6.1; override via prodigal_verse_tooltip_delay filter -> island later if needed */
	var CLOSE_DELAY = 250;

	var tip = null;
	var arrowEl = null;
	var bodyEl = null;
	var current = null;     /* anchor element the tooltip is open for */
	var openTimer = 0;
	var closeTimer = 0;
	var touchOpened = false;

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text) {
			node.textContent = text;
		}
		return node;
	}

	function buildTip() {
		if (tip) {
			return;
		}
		tip = el('div', 'pv-tooltip');
		tip.id = 'pv-tooltip';
		tip.setAttribute('role', 'tooltip');
		tip.hidden = true;
		arrowEl = el('span', 'pv-tooltip__arrow');
		bodyEl = el('div', 'pv-tooltip__body');
		tip.appendChild(bodyEl);
		tip.appendChild(arrowEl);
		tip.addEventListener('mouseenter', cancelClose);
		tip.addEventListener('mouseleave', scheduleClose);
		document.body.appendChild(tip);
	}

	function renderPassage(p, multi) {
		var wrap = el('div', 'pv-tooltip__passage');
		var text = el('p', 'pv-tooltip__text');
		var numbers = Object.keys(p.verses);
		numbers.sort(function (a, b) { return a - b; });
		var range = numbers.length > 1;
		numbers.forEach(function (n, i) {
			if (range) {
				text.appendChild(el('sup', null, n));
			}
			text.appendChild(document.createTextNode(p.verses[n] + (i < numbers.length - 1 ? ' ' : '')));
		});
		wrap.appendChild(text);
		wrap.appendChild(el('p', 'pv-tooltip__ref', p.display));
		if (p.notice) {
			wrap.appendChild(el('p', 'pv-tooltip__notice', p.notice));
		}
		if (multi && p.url) {
			var srcRow = el('p', 'pv-tooltip__ref');
			srcRow.appendChild(chapterLink(p));
			wrap.appendChild(srcRow);
		}
		return wrap;
	}

	function chapterLink(p) {
		var a = el('a', null, i18n.readFullChapter || 'Read full chapter');
		a.href = p.url;
		a.rel = 'nofollow noopener';
		a.target = '_blank';
		return a;
	}

	function fill(entry) {
		bodyEl.textContent = '';
		var multi = entry.passages.length > 1;
		entry.passages.forEach(function (p) {
			bodyEl.appendChild(renderPassage(p, multi));
		});

		/* Source row: translation, chapter link — pinned below the
		   scrolling body (FR-5.5). */
		var old = tip.querySelector('.pv-tooltip__src, .pv-tooltip__badge, .pv-tooltip__close');
		while (old) {
			old.parentNode.removeChild(old);
			old = tip.querySelector('.pv-tooltip__src, .pv-tooltip__badge, .pv-tooltip__close');
		}
		var src = el('div', 'pv-tooltip__src');
		var first = entry.passages[0];
		src.appendChild(el('span', null, first.name));
		if (!multi && config.chapterLink && first.url) {
			src.appendChild(el('span', null, '·'));
			src.appendChild(chapterLink(first));
		}
		tip.appendChild(src);

		if (config.badge) {
			var badge = el('div', 'pv-tooltip__badge');
			var link = el('a', 'pv-tooltip__badge-link');
			link.href = config.badgeUrl;
			link.rel = 'nofollow noopener';
			link.target = '_blank';
			if (config.badgeLogo) {
				/* CSS displays exactly one wordmark per theme, and a
				   display:none image drops out of the accessibility tree —
				   so both images are decorative and the link itself
				   carries the full phrase as its accessible name. */
				link.setAttribute('aria-label', i18n.badgeLabel || 'Brought to you by Prodigal');
				link.appendChild(
					document.createTextNode((i18n.broughtToYouBy || 'Brought to you by') + ' ')
				);
				[['light', config.badgeLogo], ['dark', config.badgeLogoDark]].forEach(function (pair) {
					if (!pair[1]) {
						return;
					}
					var img = document.createElement('img');
					img.className = 'pv-logo pv-logo--' + pair[0];
					img.src = pair[1];
					img.alt = '';
					img.setAttribute('aria-hidden', 'true');
					link.appendChild(img);
				});
			} else {
				link.appendChild(
					document.createTextNode(i18n.badgeLabel || 'Brought to you by Prodigal')
				);
			}
			badge.appendChild(link);
			tip.appendChild(badge);
		}

		var close = el('button', 'pv-tooltip__close', '×');
		close.type = 'button';
		close.setAttribute('aria-label', i18n.close || 'Close');
		close.addEventListener('click', hide);
		tip.appendChild(close);
	}

	function position(anchor) {
		var r = anchor.getBoundingClientRect();
		var margin = 8;
		tip.style.left = '0px';
		tip.style.top = '0px';
		var tw = tip.offsetWidth;
		var th = tip.offsetHeight;
		var vw = document.documentElement.clientWidth;

		var above = r.top - th - margin >= 0;
		var top = above
			? r.top - th - margin + window.scrollY
			: r.bottom + margin + window.scrollY;
		var left = r.left + r.width / 2 - tw / 2;
		left = Math.max(margin, Math.min(left, vw - tw - margin));
		tip.className = 'pv-tooltip ' + (above ? 'pv-tooltip--above' : 'pv-tooltip--below');
		tip.style.left = left + window.scrollX + 'px';
		tip.style.top = top + 'px';
		var arrowLeft = r.left + r.width / 2 - left - 5;
		arrowEl.style.left = Math.max(10, Math.min(arrowLeft, tw - 20)) + 'px';
	}

	function show(anchor) {
		var id = anchor.getAttribute('data-pv-id');
		var entry = data.refs && data.refs[id];
		if (!entry) {
			return;
		}
		buildTip();
		if (current && current !== anchor) {
			hide(); /* FR-6.5: one tooltip at a time. */
		}
		current = anchor;
		fill(entry);
		tip.hidden = false;
		position(anchor);
		/* Force layout so the opacity transition runs. */
		void tip.offsetWidth; // eslint-disable-line no-void
		tip.classList.add('pv-open');
		anchor.setAttribute('aria-describedby', 'pv-tooltip');
	}

	function hide() {
		cancelClose();
		window.clearTimeout(openTimer);
		if (!tip || tip.hidden) {
			return;
		}
		tip.classList.remove('pv-open');
		tip.hidden = true;
		if (current) {
			current.removeAttribute('aria-describedby');
			current = null;
		}
		touchOpened = false;
	}

	function scheduleClose() {
		cancelClose();
		closeTimer = window.setTimeout(hide, CLOSE_DELAY);
	}

	function cancelClose() {
		window.clearTimeout(closeTimer);
	}

	function anchorOf(target) {
		return target && target.closest ? target.closest('.pv-verse') : null;
	}

	/* Hover (FR-6.1). */
	document.addEventListener('mouseover', function (e) {
		var a = anchorOf(e.target);
		if (!a) {
			return;
		}
		cancelClose();
		window.clearTimeout(openTimer);
		openTimer = window.setTimeout(function () { show(a); }, OPEN_DELAY);
	});
	document.addEventListener('mouseout', function (e) {
		if (anchorOf(e.target)) {
			window.clearTimeout(openTimer);
			scheduleClose();
		}
	});

	/* Keyboard (FR-6.2, FR-7.3): focus opens, blur closes, Escape both
	   closes and stays on the link; tooltip links remain reachable
	   because blur into the tooltip cancels the close. */
	document.addEventListener('focusin', function (e) {
		var a = anchorOf(e.target);
		if (a) {
			show(a);
		} else if (tip && !tip.hidden && !tip.contains(e.target)) {
			hide();
		}
	});
	document.addEventListener('keydown', function (e) {
		if ('Escape' === e.key) {
			hide();
		}
	});

	/* Touch (FR-6.3): first tap opens and suppresses navigation;
	   tapping the link again closes; taps inside the tooltip (chapter
	   link, badge) proceed normally. Mouse clicks on the real anchor
	   navigate as any link would (the tooltip is already open from
	   hover); clicks on the button form (chapter link disabled) toggle. */
	var lastPointerType = '';
	document.addEventListener('pointerdown', function (e) {
		lastPointerType = e.pointerType || '';
	}, true);

	document.addEventListener('click', function (e) {
		var a = anchorOf(e.target);
		if (a) {
			var isButton = 'BUTTON' === a.tagName;
			if ('touch' === lastPointerType || isButton) {
				e.preventDefault();
				if (current === a && touchOpened) {
					hide();
				} else {
					show(a);
					touchOpened = true;
				}
			}
			return;
		}
		if (tip && !tip.hidden && !tip.contains(e.target)) {
			hide();
		}
	});

	window.addEventListener('resize', function () {
		if (current && tip && !tip.hidden) {
			position(current);
		}
	});
})();
