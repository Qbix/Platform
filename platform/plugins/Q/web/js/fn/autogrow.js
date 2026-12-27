(function (Q, $, window, document, undefined) {

/**
 * Q Tools
 * @module Q-tools
 */

/**
 * Plugin that allows a textbox or textarea to grow to encompass its content as it changes
 * @class Q autogrow
 * @constructor
 * @param {Object} [options] , object for an options
 * @param {Number|Element} [options.maxWidth=1000] maxWidth The input won't get larger than this number or element
 * @param {Number} [options.minWidth=0] minWidth A text input won't get smaller than this,
 * unless its container is narrower. Textareas ignore it.
 * @param {Number} [options.minHeight=0] minHeight The textarea won't get smaller than this
 * @param {Number} [options.comfortZone=10] How many pixels of padding to allocate for typing ahead
 * @param {Q.Event} [options.onResize] Triggered during a size change, its "this" object is the jQuery selector of the plugin. If used with a text input, the first parameter is the new width.
 * @default new Q.Event()
 */

Q.Tool.jQuery('Q/autogrow',

function _Q_autogrow(o) {

	var possibleEvents = 'input.Q_autogrow'
		+ 'keyup.Q_autogrow'
		+ ' blur.Q_autogrow'
		+ ' update.Q_autogrow'
		+ ' paste.Q_autogrow'
		+ ' autogrowCheck';
		
	this.addClass('Q_autogrow');

	this.filter('textarea').each(function (i) {
		var $t = $(this), t = this;

		$t.addClass('Q_autogrow_resizing');
		var $p = _surroundPlaceholders.call($t);

		++p.count;
		var $c = $t.closest('.Q_autogrow_container');
		if (!$c.length) {
			$c = $('<div id="Q_autogrow_container_'+p.count+'" class="Q_autogrow_container"></div>')
			.insertBefore($p)
			.append($p);
		}
		var c = $c[0];
		
		// a textarea wraps, so its width is left to the page's layout
		var styleWidth = t.style.width;
		if ($t.is(":visible") && styleWidth && styleWidth.indexOf('%') < 0) {
			$c.width(styleWidth);
		}

		$t.on('focus', function(){
			t.startUpdating();
		}).on('blur', function(){
			t.stopUpdating();
		});
		
		var prevH = 0;

		function updateHeight() {
			if (!$t.state('Q/autogrow')) {
				// it was probably removed
				return;
			}
			var minHeight = $t.state('Q/autogrow').minHeight || 0;
			t.style.height = '0px';
			var tH = t.scrollHeight;
			t.style.height = Math.max(minHeight, tH) + 'px';
			// Force layout so container height matches the new textarea height.
			void c.offsetHeight;
			var h = $p.outerHeight(true);
			c.style.height = h + 'px';
			if (prevH && prevH != tH) {
				var $sp = $(c.scrollingParent());
				var st = $sp.scrollTop();
				if ($sp[0] && (tH > prevH
				|| st < $sp[0].scrollHeight - $sp[0].clientHeight)) {
					$sp.scrollTop(st + tH - prevH);
				}
			}
			if (prevH && tH && prevH != tH) {
				Q.handle(o.onResize, $t, []);
			}
			prevH = tH;
		};

		this.startUpdating = function() {
			$(this).off(possibleEvents).on(possibleEvents, updateHeight);
			updateHeight();
			// One deferred pass for late layout (fonts / placeholders / keyboard).
			t.timeout1 = requestAnimationFrame
				? requestAnimationFrame(updateHeight)
				: setTimeout(updateHeight, 0);
		};

		this.stopUpdating = function(){
			$(this).off(possibleEvents);
			if (t.timeout1 != null) {
				if (typeof cancelAnimationFrame === 'function') {
					cancelAnimationFrame(t.timeout1);
				}
				clearTimeout(t.timeout1);
				t.timeout1 = null;
			}
		};
		
		updateHeight();
	});

	this.filter('input:text').each(function() {
		var $t = $(this);
		var input = $t;
		var minWidth = _resolveMinWidth($t, o);
		function updateWidth() {
			var val = input.val();
			if (!val) {
				val = input.attr('placeholder') || '';
			}

			var escaped = val.encodeHTML();
			var $testSubject = $('<div class="Q_tester"/>').css({
				fontSize: input.css('fontSize'),
				fontFamily: input.css('fontFamily'),
				fontWeight: input.css('fontWeight'),
				letterSpacing: input.css('letterSpacing'),
				padding: input.css('padding'),
				margin: input.css('margin')
			}).appendTo('body');
			$testSubject.html(escaped);

			var testerWidth = $testSubject.outerWidth(true);
			$testSubject.remove();
			var newWidth = Math.max(testerWidth + o.comfortZone, minWidth);
			var currentWidth = input.outerWidth(true);
			var maxWidth = _resolveMaxWidth($t, o);
			var available = _availableWidth(input);
			if (available > 0) {
				maxWidth = maxWidth ? Math.min(maxWidth, available) : available;
			}
			var atLeast = minWidth;
			if (maxWidth) {
				newWidth = Math.min(newWidth, maxWidth);
				atLeast = Math.min(atLeast, maxWidth);
			}
			var isValidWidthChange = (
				(newWidth < currentWidth && newWidth >= atLeast) || (newWidth > atLeast)
			);

			var $container = input.parent('.Q_placeholders_container');

			if (isValidWidthChange) {
				input.add($container).width(newWidth);
				Q.handle(o.onResize, $t, [newWidth]);
			} else if (input.width() < atLeast) {
				input.add($container).width(atLeast);
			}
			$container.css({
				width: input.css('width'),
				height: input.css('height')
			});
		};

		$(this).off(possibleEvents).on(possibleEvents, updateWidth);
		updateWidth();

	});
	
	Q.handle(o.onResize, $(this), []);

	return this;

},

{	// default options:
	maxWidth: 1000,
	minWidth: '.Q_placeholder',
	minHeight: 0,
	comfortZone: 10,
	onResize: new Q.Event(_surroundPlaceholders, 'Q/autogrow')
},

{
	remove: function () {
		this.filter('textarea').each(function () {
			this.stopUpdating(); // clear timers
		});
	}
}

);

var p = {
	count: 0
}

/**
 * Resolve minWidth option to a pixel number.
 * Supports a number, Element, or selector (e.g. '.Q_placeholder') relative to the field's parent.
 */
function _resolveMinWidth($t, o) {
	var minWidth = (typeof o.minWidth === 'string')
		? ($t.parent().children(o.minWidth)[0] || 20)
		: o.minWidth || 20;
	if (minWidth && Q.instanceOf(minWidth, Element)) {
		var cs = minWidth.computedStyle();
		var $testSubject = $('<div class="Q_tester"/>').css({
			fontSize: cs.fontSize,
			fontFamily: cs.fontFamily,
			fontWeight: cs.fontWeight,
			letterSpacing: cs.letterSpacing,
			padding: cs.padding,
			margin: cs.margin
		}).appendTo('body');
		$testSubject.html(minWidth.innerHTML);
		minWidth = $testSubject.outerWidth(true);
		$testSubject.remove();
	}
	return minWidth || 20;
}

/**
 * Resolve maxWidth option to a pixel number (or 0 if none).
 */
function _resolveMaxWidth($t, o) {
	var maxWidth = (typeof o.maxWidth === 'string')
		? $t.closest(o.maxWidth)[0]
		: o.maxWidth;
	if (!maxWidth) {
		return 0;
	}
	return Q.instanceOf(maxWidth, Element)
		? $(maxWidth).innerWidth()
		: maxWidth;
}

/**
 * Width there is for a field: that of the nearest ancestor whose own width
 * doesn't depend on its contents, less the field's padding, border and margin.
 */
function _availableWidth($field) {
	var el = $field[0].parentElement;
	while (el && el !== document.body) {
		var cs = getComputedStyle(el);
		var ps = el.parentElement && getComputedStyle(el.parentElement);
		var shrinks = cs.display.indexOf('inline') === 0 || cs.display === 'contents'
			|| cs.float !== 'none' || cs.position === 'absolute'
			|| cs.position === 'fixed' || (ps && /flex|grid/.test(ps.display));
		if (!shrinks) {
			break;
		}
		el = el.parentElement;
	}
	if (!el) {
		return 0;
	}
	// Q/placeholders moves the field's margin onto a wrapper
	var $box = $field.parent('.Q_placeholders_container');
	if (!$box.length) {
		$box = $field;
	}
	return $(el).width() - ($field.outerWidth() - $field.width())
		- ($box.outerWidth(true) - $box.outerWidth());
}

function _surroundPlaceholders() {
	var $container = this.closest('.Q_placeholders_container');
	if (!$container.length || !$(this).is('textarea')) {
		return this;
	}
	$container.css('height', 'auto');
	var $placeholder = $container.find('.Q_placeholder');
	var h = $placeholder[0].style.height;
	$placeholder[0].style.height = 'auto';
	var $t = $(this);
	// Force layout after height:auto before measuring placeholder.
	void $placeholder[0].offsetHeight;
	$t.add($container).css('min-height', $placeholder.outerHeight() + 'px');
	$placeholder[0].style.height = h;
	$t.removeClass('Q_autogrow_resizing');
	return $container;
}

})(Q, Q.jQuery, window, document);
