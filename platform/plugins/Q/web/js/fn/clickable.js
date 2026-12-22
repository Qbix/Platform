(function (Q, $, window, document, undefined) {

/**
 * Q Tools
 * @module Q-tools
 */

/**
 * Adds a cool "popping" effect to a clickable element when you press it,
 * which especially looks nice on touchscreens.
 * I originally came up with this effect at Intermagix.
 * Visual scale and opacity are driven by CSS on the element itself
 * via data-clickable and CSS variables. Gesture events stay in JS.
 * @class Q clickable
 * @constructor
 * @param {Object} [options] options for function configuration
 * @param {String} [options.className] any CSS classes to add to the element
 * @param {Object|null} [options.shadow] shadow effect configuration, or false for no shadow
 * @param {String} [options.shadow.src="{{Q}}/img/shadow3d.png"] url of the shadow image
 * @param {Number} [options.shadow.stretch=1.5] stretch
 * @param {Number} [options.shadow.dip=0.25] dip
 * @param {Number} [options.shadow.opacity=0.5] opacity
 * @param {Object} [options.press] press
 * @param {Number} [options.press.duration=100] duration
 * @param {Number} [options.press.size=0.85] size
 * @param {Number} [options.press.opacity=1] opacity
 * @param {Q.Animation.ease} [option.press.ease=Q.Animation.ease.linear] ease
 * @param {Object} [options.release] release
 * @param {Number} [options.release.duration=75] duration
 * @param {Number} [options.release.size=1.3] size
 * @param {Number} [options.release.opacity=0.5] opacity
 * @param {Q.Animation.ease} [options.release.ease=Q.Animation.ease.smooth] ease
 * @param {Object} [options.snapback] snapback
 * @param {Number} [options.snapback.duration=75] duration
 * @param {Q.Animation.ease} [options.snapback.ease=Q.Animation.ease.smooth]
 * @param {Object} [options.center] center
 * @param {Number} [options.center.x=0.5] x
 * @param {Number} [options.center.y=0.5] y
 * @param {Boolean} [options.selectable=false]
 * @param {Boolean} [options.allowCallout=false]
 * @param {Array|Element|Function} [options.triggers=null] An array or jQuery selector or function returning additional elements to trigger the clickable
 * @param {Q.Event} [options.onInvoke] onInvoke occurs as soon as the element has been successfully invoked (tap or click or keydown Enter or Space)
 * @param {Q.Event} [options.onPress] onPress occurs after the user begins a click or tap.
 * @param {Q.Event} [options.onRelease] onRelease occurs after the user ends the click or tap. This event receives parameters (event, overElement)
 * @param {Q.Event} [options.afterRelease] afterRelease occurs after the user ends the click or tap and the release animation completed. This event receives parameters (evt, overElement)
 * @param {Number} [options.cancelDistance=15] cancelDistance
 *
 */
Q.Tool.jQuery('Q/clickable', function _Q_clickable(o) {
	var $this = $(this);
	var el = $this[0];
	var state = $this.state('Q/clickable');
	var $triggers;
	var _waitingForKeyUp = false;
	var _gesture = false;
	var _released = false;
	var _pressX = 0;
	var _pressY = 0;
	var _savedZIndex = '';
	var _savedPosition = '';
	var _afterTimer = null;
	var _keyReleaseTimer = null;
	var _cancelClickTimer = null;

	state.oldStyle = el.getAttribute('style');
	state.addedClassName = [];
	state.handlers = {};

	$this.on('invoke.Q_clickable', function () {
		_handleActivate.call(el, {
			type: 'keydown',
			keyCode: 13,
			preventDefault: function () {},
			stopPropagation: function () {}
		});
	});

	_markElement();
	$triggers = _resolveTriggers();
	state.$triggers = $triggers;
	_bindTriggers();
	return this;

	function _cssEase(ease, fallback) {
		if (!ease || ease === 'linear' || ease === Q.Animation.ease.linear) {
			return 'linear';
		}
		if (typeof ease === 'string') {
			return ease;
		}
		return fallback || 'ease-in-out';
	}

	function _markElement() {
		var display, position, shadowOn;
		el.classList.add('Q_clickable');
		if (o.className) {
			String(o.className).split(/\s+/).forEach(function (cls) {
				if (cls && !el.classList.contains(cls)) {
					el.classList.add(cls);
					state.addedClassName.push(cls);
				}
			});
		}

		el.style.setProperty('--q-clickable-press-size', o.press.size);
		el.style.setProperty('--q-clickable-release-size', o.release.size);
		el.style.setProperty('--q-clickable-press-opacity', o.press.opacity);
		el.style.setProperty('--q-clickable-release-opacity', o.release.opacity);
		el.style.setProperty('--q-clickable-press-duration', o.press.duration + 'ms');
		el.style.setProperty('--q-clickable-release-duration', o.release.duration + 'ms');
		el.style.setProperty('--q-clickable-snapback-duration', o.snapback.duration + 'ms');
		el.style.setProperty('--q-clickable-press-ease', _cssEase(o.press.ease, 'linear'));
		el.style.setProperty('--q-clickable-release-ease', _cssEase(o.release.ease, 'ease-in-out'));
		el.style.setProperty('--q-clickable-origin-x', (o.center.x * 100) + '%');
		el.style.setProperty('--q-clickable-origin-y', (o.center.y * 100) + '%');

		el.setAttribute('data-clickable-selectable', o.selectable ? 'true' : 'false');
		el.setAttribute('data-clickable-callout', o.allowCallout ? 'true' : 'false');

		display = window.getComputedStyle(el).display;
		if (display === 'inline') {
			el.style.display = 'inline-block';
		}

		shadowOn = !!(o.shadow && o.shadow.src);
		if (shadowOn) {
			el.setAttribute('data-clickable-shadow', 'true');
			el.style.setProperty('--q-clickable-shadow-src', 'url("' + Q.url(o.shadow.src) + '")');
			el.style.setProperty('--q-clickable-shadow-stretch', o.shadow.stretch);
			el.style.setProperty('--q-clickable-shadow-dip', o.shadow.dip);
			el.style.setProperty('--q-clickable-shadow-opacity', o.shadow.opacity);
			position = window.getComputedStyle(el).position;
			if (position === 'static') {
				el.style.position = 'relative';
			}
		}

		if (!o.selectable) {
			el.preventSelections(true);
		}
		if (!o.allowCallout) {
			el.style.webkitTouchCallout = 'none';
		}
	}

	function _resolveTriggers() {
		var $t = $this;
		if (o.triggers) {
			$t = (typeof o.triggers === 'function')
				? $(o.triggers.call($this, o))
				: $(o.triggers);
			if ($t && $t.length) {
				$t = $t.add($this);
			} else {
				$t = $this;
			}
		}
		return $t;
	}

	function _bindTriggers() {
		if (!$triggers || !$triggers.length) {
			return;
		}
		if (!Q.info.isTouchscreen) {
			$triggers.on('mouseenter.Q_clickable', function () {
				el.classList.add('Q_hover');
			}).on('mouseleave.Q_clickable', function () {
				el.classList.remove('Q_hover');
			});
		}
		state.onStart = _handleActivate;
		state.onClick = function (evt) {
			if (state.preventDefault) {
				evt.preventDefault();
			}
			_invoke(evt);
		};
		$triggers.on('dragstart.Q_clickable', function () {
			return false;
		}).on(Q.Pointer.start, state.onStart)
		.on('keydown.Q_clickable', _handleActivate)
		.on(Q.Pointer.click, state.onClick)
		.on('focus.Q_clickable', function (evt) {
			if (state.stopPropagation) {
				evt.stopPropagation();
			}
		});
	}

	function _invoke(evt) {
		var ts = $this.state('Q/clickable');
		if (ts) {
			Q.handle(ts.onInvoke, $this, [evt, $triggers]);
		}
	}

	function _handleActivate(evt) {
		var keyCode = evt.keyCode || evt.which;
		if (_gesture || $this.css('pointer-events') === 'none') {
			return;
		}
		if (evt.type === 'keydown') {
			if ((keyCode !== 13 && keyCode !== 32) || _waitingForKeyUp) {
				return false;
			}
			_waitingForKeyUp = true;
			_keyReleaseTimer = setTimeout(function () {
				$triggers.trigger('release');
			}, o.press.duration);
			$triggers.on('keyup.Q_clickable', function () {
				$triggers.off('keyup.Q_clickable');
				_waitingForKeyUp = false;
			});
			_invoke(evt);
		}
		if (Q.Pointer.canceledClick
		|| $('.Q_discouragePointerEvents', evt.target).length) {
			return;
		}
		if (!o.selectable && $triggers[0] && $triggers[0].preventSelections) {
			$triggers[0].preventSelections(true);
		}

		_gesture = true;
		_released = false;
		_pressX = Q.Pointer.getX(evt) || 0;
		_pressY = Q.Pointer.getY(evt) || 0;
		_savedZIndex = el.style.zIndex;
		_savedPosition = el.style.position;
		if (window.getComputedStyle(el).position === 'static') {
			el.style.position = 'relative';
		}
		el.style.zIndex = 1000000;
		el.setAttribute('data-clickable', 'pressed');
		Q.handle(o.onPress, $this, [evt, $triggers]);

		$this.parents().each(function () {
			var $t = $(this);
			$t.data('Q/clickable scrollLeft', $t.scrollLeft());
			$t.data('Q/clickable scrollTop', $t.scrollTop());
			$t.data('Q/clickable transform', $t.css('transform'));
		});

		Q.Pointer.onCancelClick.set(_onCancelClick, 'Q/clickable');
		$(window).add($triggers).on('release.Q_clickable', _onRelease);
		state.onEndedKey = Q.Pointer.onEnded.set(_onRelease, state.onEndedKey);

		if (state.preventDefault) {
			evt.preventDefault();
		}
		if (state.stopPropagation) {
			evt.stopPropagation();
		}
	}

	function _onCancelClick(e, extraInfo) {
		var jq, overElement, scrolled, dx, dy, dist;
		if (!_gesture || _released) {
			return;
		}
		if (!extraInfo || !extraInfo.comingFromPointerMovement) {
			return;
		}
		jq = $(document.elementFromPoint(extraInfo.toX, extraInfo.toY));
		scrolled = false;
		$this.parents().each(function () {
			var $t = $(this);
			if ($t.data('Q/clickable scrollLeft') != $t.scrollLeft()
			|| $t.data('Q/clickable scrollTop') != $t.scrollTop()
			|| $t.data('Q/clickable transform') != $t.css('transform')) {
				scrolled = true;
				return false;
			}
		});
		dx = (extraInfo.toX || 0) - (extraInfo.fromX || _pressX);
		dy = (extraInfo.toY || 0) - (extraInfo.fromY || _pressY);
		dist = Math.sqrt(dx * dx + dy * dy);
		if (!scrolled) {
			overElement = jq.closest($triggers).length > 0;
			if (overElement && dist <= (o.cancelDistance || 0)) {
				return false;
			}
		}
		el.setAttribute('data-clickable', 'cancel');
	}

	function _overElement(evt) {
		var jq, x, y;
		if (!evt) {
			return false;
		}
		if (evt.type === 'release') {
			jq = $this;
		} else {
			x = Q.Pointer.getX(evt);
			y = Q.Pointer.getY(evt);
			jq = $(Q.Pointer.elementFromPoint(x, y));
		}
		return !Q.Pointer.canceledClick
			&& jq && jq.closest($triggers).length > 0;
	}

	function _clearParentScrollData() {
		$this.parents().each(function () {
			$(this).removeData([
				'Q/clickable scrollLeft',
				'Q/clickable scrollTop',
				'Q/clickable transform'
			]);
		});
	}

	function _finishVisual(evt, overElement) {
		var done = false;
		var endEvent = overElement ? 'animationend' : 'transitionend';
		function complete() {
			if (done) {
				return;
			}
			done = true;
			el.removeEventListener(endEvent, onEnd);
			el.removeEventListener('webkitAnimationEnd', onEnd);
			clearTimeout(_afterTimer);
			_afterTimer = null;
			el.style.transition = 'none';
			el.removeAttribute('data-clickable');
			el.style.zIndex = _savedZIndex;
			if (_savedPosition) {
				el.style.position = _savedPosition;
			} else if (!el.hasAttribute('data-clickable-shadow')) {
				el.style.position = '';
			}
			void el.offsetWidth;
			el.style.removeProperty('transition');
			var ts = $this.state('Q/clickable');
			if (ts) {
				Q.handle(ts.afterRelease, $this, [evt, overElement]);
			}
			$this.trigger('afterRelease', $this, evt, overElement);
			_gesture = false;
			_released = false;
		}
		function onEnd(e) {
			if (e && e.target !== el) {
				return;
			}
			if (overElement && e && e.animationName && e.animationName !== 'q-clickable-release') {
				return;
			}
			complete();
		}
		el.addEventListener(endEvent, onEnd);
		if (endEvent === 'animationend') {
			el.addEventListener('webkitAnimationEnd', onEnd);
		}
		_afterTimer = setTimeout(
			complete,
			(overElement ? (o.release.duration + o.snapback.duration) : o.release.duration) + 30
		);
	}

	function _onRelease(evt) {
		var overElement, ts;
		if (!_gesture || _released) {
			return;
		}
		_released = true;
		clearTimeout(_keyReleaseTimer);
		_keyReleaseTimer = null;
		Q.Pointer.onEnded.remove(state.onEndedKey);
		Q.Pointer.onCancelClick.remove('Q/clickable');
		_clearParentScrollData();

		overElement = _overElement(evt);
		if (el.getAttribute('data-clickable') === 'cancel') {
			overElement = false;
		}

		ts = $this.state('Q/clickable');
		if (ts) {
			Q.handle(ts.onRelease, $this, [evt, overElement, $triggers]);
		}

		if (overElement) {
			el.setAttribute('data-clickable', 'released');
			clearTimeout(_cancelClickTimer);
			_cancelClickTimer = state.cancelClickTimer = setTimeout(function () {
				Q.Pointer.cancelClick();
			}, 400); // give it a chance to handle clicks
		} else {
			el.setAttribute('data-clickable', 'cancel');
		}
		_finishVisual(evt, overElement);

		if (!o.selectable && $triggers[0] && $triggers[0].restoreSelections) {
			$triggers[0].restoreSelections(true);
		}

		$(window).add($triggers)
			.off('release.Q_clickable');
	}

},

{	// default options
	shadow: {
		src: "{{Q}}/img/shadow3d.png",
		stretch: 1.5,
		dip: 0.25,
		opacity: 0.5
	},
	press: {
		duration: 100,
		size: 0.95,
		opacity: 1,
		ease: Q.Animation.ease.linear
	},
	release: {
		duration: 75,
		size: 1.2,
		opacity: 0.5,
		ease: Q.Animation.ease.smooth
	},
	snapback: {
		duration: 75,
		ease: Q.Animation.ease.smooth
	},
	center: {
		x: 0.5,
		y: 0.5
	},
	timing: {
		renderingPeriod: 0,
		renderingInterval: 100,
		waitingPeriod: 0,
		waitingInterval: 100,
		renderingDelay: 1000
	},
	selectable: false,
	allowCallout: false,
	cancelDistance: 15,
	preventDefault: false,
	stopPropagation: true,
	onPress: new Q.Event(),
	onRelease: new Q.Event(),
	afterRelease: new Q.Event(),
	onInvoke: new Q.Event()
},

{
	remove: function () {
		var el = this[0];
		var state = this.state('Q/clickable');
		var $triggers = state && state.$triggers;
		var i, vars;
		clearTimeout(state && state._afterTimer);
		clearTimeout(state && state.cancelClickTimer);
		this.off('invoke.Q_clickable afterRelease');
		if ($triggers && $triggers.length) {
			$triggers.off('.Q_clickable');
			if (state.onStart) {
				$triggers.off(Q.Pointer.start, state.onStart);
			}
			if (state.onClick) {
				$triggers.off(Q.Pointer.click, state.onClick);
			}
			$triggers.off('keyup.Q_clickable');
		}
		$(window).off('release.Q_clickable');
		if (state) {
			Q.Pointer.onEnded.remove(state.onEndedKey);
			Q.Pointer.onCancelClick.remove('Q/clickable');
		}
		if (el) {
			el.classList.remove('Q_clickable', 'Q_hover');
			el.removeAttribute('data-clickable');
			el.removeAttribute('data-clickable-shadow');
			el.removeAttribute('data-clickable-selectable');
			el.removeAttribute('data-clickable-callout');
			vars = [
				'--q-clickable-press-size',
				'--q-clickable-release-size',
				'--q-clickable-press-opacity',
				'--q-clickable-release-opacity',
				'--q-clickable-press-duration',
				'--q-clickable-release-duration',
				'--q-clickable-snapback-duration',
				'--q-clickable-press-ease',
				'--q-clickable-release-ease',
				'--q-clickable-origin-x',
				'--q-clickable-origin-y',
				'--q-clickable-shadow-src',
				'--q-clickable-shadow-stretch',
				'--q-clickable-shadow-dip',
				'--q-clickable-shadow-opacity'
			];
			for (i = 0; i < vars.length; i++) {
				el.style.removeProperty(vars[i]);
			}
			if (state && state.addedClassName) {
				for (i = 0; i < state.addedClassName.length; i++) {
					el.classList.remove(state.addedClassName[i]);
				}
			}
			if (el.restoreSelections) {
				el.restoreSelections();
			}
			if (state && state.oldStyle != null) {
				el.setAttribute('style', state.oldStyle);
			} else {
				el.removeAttribute('style');
			}
		}
	}
}

);

})(Q, Q.jQuery, window, document);
