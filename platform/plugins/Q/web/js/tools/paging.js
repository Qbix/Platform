(function (Q, $) {
/**
 * @module Q-tools
 */
	
/**
 * Implements a way to display a paging indicator, especially on a mobile phone
 * @class Q paging
 * @constructor
 * @param {Object} [options] Override various options for this tool
 * @param {Number} [options.index] The index of the current page, null means nothing selected
 * @param {Number} [options.total] The total number of pages
 * @param {Object} [options.pages] Information about the pages and their indicators
 * @param {Number} [options.pages.total=5] The number of dots corresponding to the max
 * @param {String} [options.pages.current] Override the img src representing the current page
 * @param {String} [options.pages.other] Override the img src representing the other pages
 * @param {String|Array|Function} [options.colors] When set, the dots are drawn as
 *   colored CSS circles instead of images. Pass one color (applied to every dot),
 *   an array of colors (one per dot index), or a function (index, total) => color.
 *   The current dot uses the full color; the others use a washed-out variant
 *   derived with Q.Color so they recede without a separate asset. Leave unset
 *   (falsy) to keep the classic image dots.
 * @param {Number} [options.inactiveDesaturate=0.55] Fraction of saturation to
 *   remove from non-current dots when colors are used (0..1).
 * @param {Number} [options.inactiveLift=0.15] Fraction to lift non-current dots
 *   toward white when colors are used (0..1).
 * @return {Q.Tool}
 */
Q.Tool.define('Q/paging', function (options) {

	var tool = this;
	var state = this.state;
	if (!('total' in tool.state)) {
		throw new Q.Error("options.total is required");
	}

	tool.refresh();
	tool.Q.onStateChanged('index').set(tool.refresh.bind(tool), tool);
	tool.Q.onStateChanged('total').set(tool.refresh.bind(tool), tool);

},

{
	index: null,
	total: null,
	colors: null,
	inactiveDesaturate: 0.55,
	inactiveLift: 0.15,
	pages: {
		current: '{{Q}}/img/paging/dot-white.png',
		other: '{{Q}}/img/paging/dot-gray.png'
	}
},

{
	refresh: function () {
		var tool = this;
		var state = tool.state;
		var index = state.index;
		var total = state.total;
		if (!Q.isInteger(state.total) || state.total < 0) {
			throw new Q.Error("Q/paging: total is not valid: " + state.total);
		}
		$(tool.element).empty();
		for (var i=0; i<=state.total-1; ++i) {
			var isCurrent = (i === index);
			var cls = 'Q_paging_dot '
				+ (isCurrent ? 'Q_paging_dot_current' : 'Q_paging_dot_other');
			if (state.colors) {
				// Colored CSS dots. The current dot shows its full color; the
				// others are washed out with Q.Color so they recede, no second
				// asset needed. Minimal box styles are inline so the tool needs
				// no stylesheet; callers can still restyle via the classes.
				var base = tool.colorFor(i);
				var color = isCurrent ? base
					: Q.Color.desaturate(base, state.inactiveDesaturate, state.inactiveLift);
				$('<span />').attr('class', cls).css({
					'display': 'inline-block',
					'width': '0.6em', 'height': '0.6em',
					'border-radius': '50%',
					'margin': '0 0.2em',
					'background-color': color,
					'vertical-align': 'middle'
				}).appendTo(tool.element);
			} else {
				$('<img />').attr({
					'src': Q.url(isCurrent ? state.pages.current : state.pages.other),
					'class': cls
				}).appendTo(tool.element);
			}
		}
	},
	/**
	 * Resolve the base color for a dot from the colors option, which may be a
	 * single color, an array indexed by dot, or a function (index, total) => color.
	 * @method colorFor
	 * @param {Number} i the dot index
	 * @return {String} a color Q.Color accepts
	 */
	colorFor: function (i) {
		var state = this.state, c = state.colors;
		if (typeof c === 'function') { return c(i, state.total); }
		if (Q.isArrayLike(c)) { return c[i] != null ? c[i] : c[c.length - 1]; }
		return c;
	}
});

})(Q, Q.jQuery);