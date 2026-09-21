/**
 * Crumbs theme javascript
 */
(function () {
	'use strict';

	if (typeof window === 'undefined') return;
	var cfg = window.CrumbsConfig || {};
	var i18n = cfg.i18n || {};

	applyAsyncStyles();

	document.addEventListener('DOMContentLoaded', function () {
		markCurrentNavItems();
		initMobileMenu();
		initCodeWindowCopy();
		initShareCopy();
		initSearchForms();
		hydrateLikeState();
		initLikes();
		initAjaxComments();
		integratePrismToolbar();
		whenIdle(recordView);
	});

	function applyAsyncStyles() {
		document.querySelectorAll('link[data-crumbs-async]').forEach(function (link) {
			link.removeAttribute('data-crumbs-async');
			link.rel = 'stylesheet';
		});
	}

	function markCurrentNavItems() {
		var here = normalizePath(window.location.pathname);
		var links = document.querySelectorAll(
			'.header-nav a[href], .header-nav-mobile a[href], .sidebar-nav a[href], .footer-nav a[href]'
		);

		links.forEach(function (link) {
			var path;
			try {
				var url = new URL(link.href, window.location.origin);
				if (url.origin !== window.location.origin) return;
				path = normalizePath(url.pathname);
			} catch (e) {
				return;
			}

			if (path !== here) return;

			link.setAttribute('aria-current', 'page');
			var item = link.closest('li');
			if (item) item.classList.add('current-menu-item');
		});
	}

	function normalizePath(path) {
		if (!path) return '/';
		return path.length > 1 ? path.replace(/\/+$/, '') : path;
	}

	function initSearchForms() {
		if (!cfg.searchUrl) return;

		document.querySelectorAll('form[data-crumbs-search]').forEach(function (form) {
			form.addEventListener('submit', function (e) {
				var field = form.querySelector('input[name="s"]');
				if (!field) return;

				var term = field.value.trim();
				if (!term) return;

				e.preventDefault();
				window.location.href = cfg.searchUrl + encodeURIComponent(term) + '/';
			});
		});
	}

	function whenIdle(fn) {
		if (typeof window.requestIdleCallback === 'function') {
			window.requestIdleCallback(fn, { timeout: 2000 });
			return;
		}
		setTimeout(fn, 500);
	}

	function readCookie(name) {
		var parts = document.cookie ? document.cookie.split('; ') : [];
		for (var i = 0; i < parts.length; i++) {
			var eq = parts[i].indexOf('=');
			if (eq > -1 && decodeURIComponent(parts[i].slice(0, eq)) === name) {
				return decodeURIComponent(parts[i].slice(eq + 1));
			}
		}
		return null;
	}

	function isLoggedIn() {
		return (document.cookie || '').indexOf('wordpress_logged_in_') > -1;
	}

	var sessionPromise = null;
	function getSession() {
		if (sessionPromise) return sessionPromise;
		if (!cfg.sessionUrl) return Promise.resolve({});

		sessionPromise = fetchSession(cfg.sessionUrl)
			.catch(function () {
				return cfg.sessionFallbackUrl
					? fetchSession(cfg.sessionFallbackUrl)
					: {};
			})
			.catch(function () { return {}; });

		return sessionPromise;
	}

	function fetchSession(url) {
		return fetch(url, {
			method: 'GET',
			credentials: 'same-origin',
			cache: 'no-store'
		})
			.then(function (r) {
				if (!r.ok) throw new Error('session ' + r.status);
				return r.json();
			})
			.then(function (res) {
				var data = (res && res.data) || {};
				if (!data.likeNonce && !data.commentNonce) throw new Error('empty session');
				return data;
			});
	}

	function restHeaders(session) {
		return session && session.restNonce ? { 'X-WP-Nonce': session.restNonce } : {};
	}

	function hydrateLikeState() {
		document.querySelectorAll('.crumbs-like-btn[data-hydrate-liked="1"]').forEach(function (btn) {
			var postId = btn.getAttribute('data-post-id');
			if (!postId) return;
			if (readCookie('crumbs_liked_' + postId) === null) return;
			setLikedState(btn, true);
		});
	}

	function setLikedState(btn, isLiked) {
		btn.setAttribute('aria-pressed', isLiked ? 'true' : 'false');
		btn.setAttribute('data-liked', isLiked ? '1' : '0');
		btn.classList.toggle('is-liked', isLiked);
		var path = btn.querySelector('svg path');
		if (path) path.setAttribute('fill', isLiked ? '#ff5959' : 'currentColor');
	}

	function recordView() {
		if (!cfg.isPost || !cfg.viewUrl || !cfg.postId) return;

		var fd = new FormData();
		fd.append('post_id', String(cfg.postId));

		var send = function (session) {
			return fetch(cfg.viewUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: restHeaders(session),
				body: fd,
				keepalive: true
			})
				.then(function (r) { return r.json(); })
				.then(function (res) { updateCounts(cfg.postId, res && res.counts); })
				.catch(function () { /* swallow */ });
		};

		if (isLoggedIn()) {
			getSession().then(send);
			return;
		}

		try {
			send(null);
		} catch (e) {
			if (navigator.sendBeacon) navigator.sendBeacon(cfg.viewUrl, fd);
		}
	}

	function updateCounts(postId, counts) {
		if (!counts) return;

		var views = document.querySelector('[data-crumbs-views="' + postId + '"] .crumbs-view-count');
		if (views && typeof counts.views !== 'undefined') {
			views.textContent = formatNumber(counts.views);
		}

		var like = document.querySelector('.crumbs-like-btn[data-post-id="' + postId + '"] .crumbs-like-count');
		if (like && typeof counts.likes !== 'undefined' && !like.closest('button').disabled) {
			like.textContent = formatNumber(counts.likes);
		}
	}

	function initMobileMenu() {
		var toggle = document.querySelector('.crumbs-menu-toggle');
		var panel = document.getElementById('crumbs-mobile-menu');
		if (!toggle || !panel) return;
		toggle.addEventListener('click', function () {
			var expanded = toggle.getAttribute('aria-expanded') === 'true';
			toggle.setAttribute('aria-expanded', String(!expanded));
			panel.classList.toggle('hidden');
		});
	}

	function initCodeWindowCopy() {
		document.querySelectorAll('.code-window .code-copy').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var win = btn.closest('.code-window');
				if (!win) return;
				var pre = win.querySelector('pre');
				if (!pre) return;
				var text = pre.innerText;
				copyToClipboard(text).then(function () {
					flashLabel(btn, i18n.copied || 'Copied!');
				}).catch(function () {
					flashLabel(btn, i18n.copyFailed || 'Copy failed');
				});
			});
		});
	}

	function initShareCopy() {
		document.querySelectorAll('[data-crumbs-copy-link]').forEach(function (btn) {
			var originalChildren = Array.prototype.map.call(btn.childNodes, function (n) {
				return n.cloneNode(true);
			});
			btn.addEventListener('click', function () {
				var url = btn.getAttribute('data-crumbs-copy-link') || '';
				copyToClipboard(url).then(function () {
					replaceWithText(btn, i18n.copied || 'Copied!');
					setTimeout(function () {
						restoreChildren(btn, originalChildren);
					}, 1500);
				});
			});
		});
	}

	function initLikes() {
		if (!cfg.likeUrl) return;

		document.querySelectorAll('.crumbs-like-btn').forEach(function (btn) {
			btn.addEventListener('pointerenter', getSession, { once: true });
			btn.addEventListener('pointerdown', getSession, { once: true });
			btn.addEventListener('focus', getSession, { once: true });

			btn.addEventListener('click', function () {
				if (btn.disabled) return;
				btn.disabled = true;

				var postId = btn.getAttribute('data-post-id');
				var countEl = btn.querySelector('.crumbs-like-count');
				var wasLiked = btn.getAttribute('data-liked') === '1';
				var oldCount = countEl ? countEl.textContent : null;

				setLikedState(btn, !wasLiked);
				if (countEl) {
					var next = Number(String(oldCount).replace(/[^\d]/g, '')) + (wasLiked ? -1 : 1);
					countEl.textContent = formatNumber(Math.max(0, next));
				}

				getSession()
					.then(function (session) {
						var fd = new FormData();
						fd.append('nonce', session.likeNonce || '');
						fd.append('post_id', postId);

						return fetch(cfg.likeUrl, {
							method: 'POST',
							credentials: 'same-origin',
							headers: restHeaders(session),
							body: fd
						});
					})
					.then(function (r) { return r.json(); })
					.then(function (res) {
						if (!res || !res.success || !res.data) throw new Error('rejected');
						if (countEl) countEl.textContent = formatNumber(res.data.count);
						setLikedState(btn, res.data.action === 'liked');
					})
					.catch(function () {
						setLikedState(btn, wasLiked);
						if (countEl && null !== oldCount) countEl.textContent = oldCount;
					})
					.finally(function () { btn.disabled = false; });
			});
		});
	}

	function errorMessage(res, fallback) {
		if (res && res.data && res.data.message) return res.data.message;
		if (res && res.message) return res.message;
		return fallback;
	}

	function initAjaxComments() {
		var form = document.getElementById('commentform');
		if (!form || !cfg.commentUrl) return;

		form.addEventListener('focusin', getSession, { once: true });

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var submit = form.querySelector('[type="submit"]');
			var oldText = submit ? submit.textContent : '';
			if (submit) { submit.disabled = true; submit.textContent = i18n.sending || 'Sending…'; }

			getSession()
				.then(function (session) {
					var fd = new FormData(form);
					fd.append('nonce', session.commentNonce || '');

					return fetch(cfg.commentUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: restHeaders(session),
						body: fd
					});
				})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						insertNewComment(res.data || {});
						form.reset();
						resetReplyForm();
						announce(form, (res.data && res.data.message) || i18n.commentSent, 'success');
					} else {
						announce(form, errorMessage(res, i18n.commentErr), 'error');
					}
				})
				.catch(function () {
					announce(form, i18n.commentErr || 'Error', 'error');
				})
				.finally(function () {
					if (submit) { submit.disabled = false; submit.textContent = oldText; }
				});
		});
	}

	function insertNewComment(data) {
		if (!data || !data.html) return;

		var html = data.html;
		var parentId = parseInt(data.comment_parent || 0, 10);
		var commentsSection = document.getElementById('comments');
		if (!commentsSection) return;

		var newNode = buildNode(html);
		if (!newNode) return;

		if (parentId > 0) {
			var parentLi = document.getElementById('comment-' + parentId);
			if (!parentLi) {
				appendTopLevel(newNode, commentsSection);
			} else {
				var children = parentLi.querySelector(':scope > ol.children');
				if (!children) {
					children = document.createElement('ol');
					children.className = 'children list-none p-0 m-0 ml-12 pl-4 border-l-2 border-[#EAEAEA] space-y-5 mt-5';
					parentLi.appendChild(children);
				}
				children.appendChild(newNode);
			}
		} else {
			appendTopLevel(newNode, commentsSection);
		}

		try {
			newNode.scrollIntoView({ behavior: 'smooth', block: 'center' });
		} catch (e) { /* older browsers */ }

		newNode.classList.add('ring-2', 'ring-amber-300', 'rounded-xl', 'transition-shadow');
		setTimeout(function () {
			newNode.classList.remove('ring-2', 'ring-amber-300');
		}, 2500);
	}

	function appendTopLevel(newNode, commentsSection) {
		var list = commentsSection.querySelector('ol.space-y-8');
		if (!list) {
			list = document.createElement('ol');
			list.className = 'space-y-8 list-none p-0 mt-8';
			commentsSection.appendChild(list);
		}
		list.appendChild(newNode);
	}

	function buildNode(html) {
		var doc = new DOMParser().parseFromString(String(html).trim(), 'text/html');
		return doc.body && doc.body.firstElementChild
			? document.importNode(doc.body.firstElementChild, true)
			: null;
	}

	function resetReplyForm() {
		if (typeof window.addComment === 'undefined') return;
		var cancelLink = document.getElementById('cancel-comment-reply-link');
		if (cancelLink && typeof window.addComment.cancelEvent === 'function') {
			window.addComment.cancelEvent({ preventDefault: function () {} });
		}
	}

	function announce(form, msg, type) {
		var existing = form.querySelector('.crumbs-comment-flash');
		if (existing) existing.remove();
		var el = document.createElement('div');
		el.className = 'crumbs-comment-flash mt-3 rounded-lg px-3 py-2 text-[12px] ' +
			(type === 'success' ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800');
		el.setAttribute('role', 'status');
		el.textContent = msg;
		form.appendChild(el);
	}

	function integratePrismToolbar() {
		/* no-op */
	}

	function copyToClipboard(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve, reject) {
			try {
				var ta = document.createElement('textarea');
				ta.value = text;
				ta.style.position = 'fixed';
				ta.style.opacity = '0';
				document.body.appendChild(ta);
				ta.select();
				document.execCommand('copy');
				document.body.removeChild(ta);
				resolve();
			} catch (e) { reject(e); }
		});
	}

	function flashLabel(btn, message) {
		var label = btn.querySelector('span') || btn;
		var original = label.textContent;
		label.textContent = message;
		setTimeout(function () { label.textContent = original; }, 1500);
	}

	function replaceWithText(node, text) {
		while (node.firstChild) node.removeChild(node.firstChild);
		node.appendChild(document.createTextNode(text));
	}

	function restoreChildren(node, originalChildren) {
		while (node.firstChild) node.removeChild(node.firstChild);
		originalChildren.forEach(function (child) {
			node.appendChild(child.cloneNode(true));
		});
	}

	function formatNumber(n) {
		try { return new Intl.NumberFormat(cfg.locale || undefined).format(Number(n)); }
		catch (e) { return String(n); }
	}
})();
