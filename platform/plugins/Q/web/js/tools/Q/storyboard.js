/**
 * Q/storyboard tool
 *
 * Renders an interactive animated storyboard from declarative JSON content.
 * Content is loaded via Q.Text or passed directly. The JSON describes chapters,
 * each with scenes and optional concept drill-downs. Each scene has a `view`
 * of SVG element descriptors rendered with staggered entrance animations,
 * per-element animation presets, smart scene transitions, and timed captions.
 *
 * Text references use the standard Q.Text format:
 *   "title": "plain string"
 *   "title": ["MyPlugin/storyboard", ["chapters", "intro", "title"]]
 *
 * Usage:
 *   Q.activate(element, 'Q/storyboard', {
 *     content: 'MyPlugin/storyboard',
 *     theme: { accent: '#e11d48' }
 *   });
 *
 * Custom element types:
 *   Q.Tool.define.elementTypes['myType'] = function (data, element, helpers) { return '<svg>…</svg>'; };
 */
(function (Q, $, undefined) {

"use strict";

var _customTypes = {};

// ============================================================
// ANIMATION PRESETS
// ============================================================
var PRESETS = {
	'fade-in':     { props: { opacity: [0, 1] }, duration: 500, easing: 'ease' },
	'fade-up':     { props: { opacity: [0, 1], transform: ['translateY(20px)', 'translateY(0)'] }, duration: 500, easing: 'ease' },
	'fade-down':   { props: { opacity: [0, 1], transform: ['translateY(-20px)', 'translateY(0)'] }, duration: 500, easing: 'ease' },
	'fade-left':   { props: { opacity: [0, 1], transform: ['translateX(30px)', 'translateX(0)'] }, duration: 500, easing: 'ease' },
	'fade-right':  { props: { opacity: [0, 1], transform: ['translateX(-30px)', 'translateX(0)'] }, duration: 500, easing: 'ease' },
	'scale-in':    { props: { opacity: [0, 1], transform: ['scale(0.85)', 'scale(1)'] }, duration: 500, easing: 'cubic-bezier(0.34,1.56,0.64,1)' },
	'scale-up':    { props: { opacity: [0, 1], transform: ['scale(0.5)', 'scale(1)'] }, duration: 600, easing: 'cubic-bezier(0.34,1.56,0.64,1)' },
	'zoom-in':     { props: { opacity: [0, 1], transform: ['scale(1.3)', 'scale(1)'] }, duration: 500, easing: 'ease-out' },
	'drop-in':     { props: { opacity: [0, 1], transform: ['translateY(-40px) scale(0.9)', 'translateY(0) scale(1)'] }, duration: 600, easing: 'cubic-bezier(0.34,1.56,0.64,1)' },
	'slide-left':  { props: { opacity: [0, 1], transform: ['translateX(60px)', 'translateX(0)'] }, duration: 500, easing: 'ease-out' },
	'slide-right': { props: { opacity: [0, 1], transform: ['translateX(-60px)', 'translateX(0)'] }, duration: 500, easing: 'ease-out' },
	'draw':        { special: 'draw' },
	'pulse':       { special: 'pulse' },
	'glow':        { special: 'glow', props: { opacity: [0.4, 1] }, duration: 2000, loop: true }
};

// ============================================================
// SCENE TRANSITION TYPES
// ============================================================
var TRANSITIONS = {
	'fade':         { outClass: 'qsb-t-fade-out',       inClass: 'qsb-t-fade-in' },
	'slide-left':   { outClass: 'qsb-t-slide-left-out', inClass: 'qsb-t-slide-left-in' },
	'slide-right':  { outClass: 'qsb-t-slide-right-out',inClass: 'qsb-t-slide-right-in' },
	'slide-up':     { outClass: 'qsb-t-slide-up-out',   inClass: 'qsb-t-slide-up-in' },
	'zoom-in':      { outClass: 'qsb-t-zoom-out',       inClass: 'qsb-t-zoom-in' },
	'none':         { outClass: '',                      inClass: '' }
};

Q.Tool.define("Q/storyboard", function () {
	var tool = this;
	var state = tool.state;

	if (state.data) {
		_init(tool, state.data);
	} else {
		var textKey = state.content || 'Q/storyboard';
		Q.Text.get(textKey, function (err, text) {
			if (err) {
				tool.element.innerHTML = '<div style="padding:40px;text-align:center;color:#8d939f;">'
					+ 'Failed to load storyboard content.</div>';
				return;
			}
			tool._textKey = textKey;
			_init(tool, text);
		});
	}
},

{ // default state
	content: null,
	data: null,
	theme: null,
	disableKeyboard: false,
	disableSwipe: false,
	disableCaptions: false,
	narrate: false,          // set true to speak captions via Q.Speech
	narratePause: 400,       // ms pause between spoken captions
	transitionDuration: 300, // ms for scene transition
	speechReplacements: null // object of word→spoken-word replacements for speech synthesis
	                         // e.g. { 'API': 'A P I', 'Safebox': 'Safe box' }
},

{ // methods
	goTo: function (sceneId) {
		var tool = this;
		var scene = tool._graph[sceneId];
		if (!scene) return;

		if (tool._raf) { cancelAnimationFrame(tool._raf); tool._raf = null; }
		_clearCaptions(tool);

		var prev = tool._current;
		tool._current = scene;

		if (location.hash !== '#' + sceneId) {
			history.replaceState(null, '', '#' + sceneId);
		}

		_updateBreadcrumb(tool, scene);
		_transitionTo(tool, scene, prev);
		_updateNav(tool, scene);

		tool.$toc.find('.qsb-toc-item').removeClass('active');
		tool.$toc.find('[data-scene="' + scene.chapter + '"]').addClass('active');

		if (tool.element.dispatchEvent) {
			tool.element.dispatchEvent(new CustomEvent('qsb-navigate', {
				detail: { sceneId: sceneId, scene: scene }
			}));
		}
	},

	next: function () {
		if (this._current && this._current.next) this.goTo(this._current.next);
	},

	prev: function () {
		if (this._current && this._current.prev) this.goTo(this._current.prev);
	},

	progress: function () {
		var graph = this._graph;
		if (!graph || !graph._allScenes) return { current: 0, total: 0, sceneId: '' };
		var cur = this._current;
		var idx = cur ? graph._allScenes.indexOf(cur) : -1;
		return { current: idx + 1, total: graph._allScenes.length, sceneId: cur ? cur.id : '' };
	}
});

Q.Tool.define.elementTypes = _customTypes;

// ============================================================
// TEXT RESOLUTION — supports plain strings and Q.Text references
// ============================================================

/**
 * Resolve a text value. Accepts:
 *   "plain string" — returned as-is
 *   ["textFile", ["path", "parts"]] — resolved from loaded data or Q.Text
 * @param {string|Array} val
 * @param {Object} data - the loaded content data
 * @param {string} [fallback]
 * @return {string}
 */
function _resolveText(val, data, fallback) {
	if (val == null) return fallback || '';
	if (typeof val === 'string') return val;
	// Q.Text reference: [textFile, [path, parts]]
	if (Array.isArray(val) && val.length >= 2 && typeof val[0] === 'string' && Array.isArray(val[1])) {
		// If it references the same text file we already loaded, resolve locally
		var path = val[1];
		var v = data;
		for (var i = 0; i < path.length; i++) {
			v = v && v[path[i]];
		}
		if (v != null) return String(v);
		// Cross-file reference — try Q.Text cache
		if (Q.Text && Q.Text._cache && Q.Text._cache[val[0]]) {
			v = Q.Text._cache[val[0]];
			for (var j = 0; j < path.length; j++) {
				v = v && v[path[j]];
			}
			if (v != null) return String(v);
		}
		return fallback || path[path.length - 1] || '';
	}
	return String(val);
}

function _t(data, path, fallback) {
	if (!data) return fallback || path;
	var parts = path.split('.');
	var v = data;
	for (var i = 0; i < parts.length; i++) {
		v = v && v[parts[i]];
	}
	return (v != null) ? v : (fallback != null ? fallback : path);
}

function _svgText(data, key) {
	return _t(data, 'svg.' + key, key);
}

function _esc(s) {
	return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function _translateSvg(container, data) {
	if (!data || !data.svg) return;
	var nodes = container.querySelectorAll('[data-t]');
	for (var i = 0; i < nodes.length; i++) {
		var key = nodes[i].getAttribute('data-t');
		if (data.svg[key] != null) {
			nodes[i].textContent = data.svg[key];
		}
	}
}

// ============================================================
// INIT
// ============================================================
function _init(tool, data) {
	tool._data = data;
	tool._graph = _buildGraph(data);
	tool._current = null;
	tool._captionTimers = [];
	tool._captionSeq = 0;
	tool._speechActive = false;

	var element = tool.element;
	element.innerHTML = '';
	element.classList.add('qsb-storyboard');
	element.setAttribute('tabindex', '0');

	_applyTheme(element, tool.state.theme, data.theme);

	tool.$toc = $('<nav class="qsb-toc"></nav>').appendTo(element);
	tool.$bc = $('<div class="qsb-breadcrumb"></div>').appendTo(element);
	tool.$stage = $('<div class="qsb-stage"></div>').appendTo(element);
	tool.$counter = $('<div class="qsb-counter"></div>').appendTo(element);
	tool.$nav = $('<nav class="qsb-nav"></nav>').appendTo(element);

	_buildTOC(tool);

	var initial = (location.hash || '').replace('#', '') || null;
	if (!initial || !tool._graph[initial]) {
		var chs = data.chapters;
		initial = (chs && chs.length) ? chs[0].id : 'intro';
	}
	tool.goTo(initial);

	$(window).on('hashchange.qsb-' + tool.prefix, function () {
		var id = (location.hash || '').replace('#', '');
		if (id && tool._graph[id] && id !== (tool._current || {}).id) {
			tool.goTo(id);
		}
	});

	if (!tool.state.disableKeyboard) {
		$(document).on('keydown.qsb-' + tool.prefix, function (e) {
			if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
			if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { e.preventDefault(); tool.next(); }
			if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { e.preventDefault(); tool.prev(); }
		});
	}

	if (!tool.state.disableSwipe) {
		_initSwipe(tool);
	}
}

function _applyTheme(element, stateTheme, dataTheme) {
	var theme = {};
	if (dataTheme) { for (var k in dataTheme) { theme[k] = dataTheme[k]; } }
	if (stateTheme) { for (var k2 in stateTheme) { theme[k2] = stateTheme[k2]; } }
	for (var token in theme) {
		if (theme[token]) element.style.setProperty('--qsb-' + token, theme[token]);
	}
}

function _initSwipe(tool) {
	var startX = 0, startY = 0, tracking = false;
	var stage = tool.$stage[0];
	if (!stage) return;
	stage.addEventListener('touchstart', function (e) {
		if (e.touches.length !== 1) return;
		startX = e.touches[0].clientX; startY = e.touches[0].clientY; tracking = true;
	}, { passive: true });
	stage.addEventListener('touchend', function (e) {
		if (!tracking) return; tracking = false;
		var touch = e.changedTouches[0]; if (!touch) return;
		var dx = touch.clientX - startX, dy = touch.clientY - startY;
		if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) {
			if (dx < 0) tool.next(); else tool.prev();
		}
	}, { passive: true });
}

// ============================================================
// SCENE GRAPH
// ============================================================
function _buildGraph(data) {
	var chapters = data.chapters || [];
	var graph = {}, allScenes = [];

	chapters.forEach(function (ch, ci) {
		if (!ch || !ch.id) return;
		var main = {
			id: ch.id, chapter: ch.id, chapterIdx: ci, isMain: true,
			chapterData: ch, conceptIds: [], conceptData: ch.concepts || []
		};
		(ch.concepts || []).forEach(function (c) { if (c && c.id) main.conceptIds.push(c.id); });
		graph[ch.id] = main; allScenes.push(main);

		(ch.concepts || []).forEach(function (c) {
			if (!c || !c.id) return;
			graph[c.id] = { id: c.id, chapter: ch.id, chapterIdx: ci, isMain: false, chapterData: ch, conceptData: c };
			allScenes.push(graph[c.id]);
		});
	});

	for (var i = 0; i < allScenes.length; i++) {
		if (i > 0) allScenes[i].prev = allScenes[i - 1].id;
		if (i < allScenes.length - 1) allScenes[i].next = allScenes[i + 1].id;
	}
	graph._chapters = chapters;
	graph._allScenes = allScenes;
	return graph;
}

// ============================================================
// TOC
// ============================================================
function _buildTOC(tool) {
	var d = tool._data;
	var html = '<div class="qsb-toc-toggle" aria-label="' + _t(d,'nav.toc','Contents') + '">☰</div>';
	html += '<div class="qsb-toc-list">';
	(d.chapters || []).forEach(function (ch) {
		if (!ch || !ch.id) return;
		var title = _resolveText(ch.title, d, ch.id);
		html += '<div class="qsb-toc-item" data-scene="' + ch.id + '">' +
			'<span class="qsb-toc-label">' + _esc(title) + '</span></div>';
	});
	html += '</div>';
	tool.$toc.html(html);
	tool.$toc.on('click', '.qsb-toc-item', function () {
		tool.goTo($(this).data('scene')); tool.$toc.find('.qsb-toc-list').removeClass('open');
	});
	tool.$toc.on('click', '.qsb-toc-toggle', function () {
		tool.$toc.find('.qsb-toc-list').toggleClass('open');
	});
}

// ============================================================
// BREADCRUMB
// ============================================================
function _updateBreadcrumb(tool, scene) {
	var d = tool._data;
	var first = (d.chapters && d.chapters[0]) || {};
	var html = '<span class="qsb-bc-link" data-go="' + (first.id || '') + '">' + _t(d,'nav.home','Start') + '</span>';
	html += ' <span class="qsb-bc-sep">›</span> ';
	var chTitle = _resolveText(scene.chapterData.title, d, scene.chapter);
	html += '<span class="qsb-bc-link" data-go="' + scene.chapter + '">' + _esc(chTitle) + '</span>';
	if (!scene.isMain && scene.conceptData) {
		var cTitle = _resolveText(scene.conceptData.title, d, scene.id);
		html += ' <span class="qsb-bc-sep">›</span> ';
		html += '<span class="qsb-bc-leaf">' + _esc(cTitle) + '</span>';
	}
	tool.$bc.html(html);
	tool.$bc.find('[data-go]').on('click', function () { tool.goTo($(this).data('go')); });
}

// ============================================================
// NAV + COUNTER
// ============================================================
function _updateNav(tool, scene) {
	var d = tool._data;
	var html = '';
	if (scene.prev) {
		html += '<button class="qsb-btn qsb-btn-prev" data-go="' + scene.prev + '">← ' + _t(d,'nav.prev','Back') + '</button>';
	}
	if (scene.isMain && scene.conceptIds.length) {
		scene.conceptData.forEach(function (c) {
			if (!c || !c.id) return;
			var cTitle = _resolveText(c.title, d, c.id);
			html += '<button class="qsb-btn qsb-btn-concept" data-go="' + c.id + '">⤵ ' + _esc(cTitle) + '</button>';
		});
	}
	if (scene.next) {
		html += '<button class="qsb-btn qsb-btn-next" data-go="' + scene.next + '">' + _t(d,'nav.next','Next') + ' →</button>';
	}
	tool.$nav.html(html);
	tool.$nav.find('[data-go]').on('click', function () { tool.goTo($(this).data('go')); });

	var prog = tool.progress();
	tool.$counter.html(prog.current + ' / ' + prog.total);
}

// ============================================================
// TRANSITIONS between scenes
// ============================================================
function _transitionTo(tool, scene, prevScene) {
	var stage = tool.$stage[0];
	var src = scene.isMain ? scene.chapterData : scene.conceptData;
	if (!src) { stage.innerHTML = ''; return; }

	var dur = tool.state.transitionDuration;
	var transName = src.transition || 'fade';
	var trans = TRANSITIONS[transName] || TRANSITIONS['fade'];

	// Determine direction: if navigating backward, reverse slide transitions
	var goingBack = false;
	if (prevScene && scene) {
		var graph = tool._graph;
		var allScenes = graph._allScenes || [];
		goingBack = allScenes.indexOf(scene) < allScenes.indexOf(prevScene);
	}
	if (goingBack) {
		if (transName === 'slide-left') trans = TRANSITIONS['slide-right'];
		else if (transName === 'slide-right') trans = TRANSITIONS['slide-left'];
	}

	// Exit transition on current content
	var oldScene = stage.querySelector('.qsb-scene');
	if (oldScene && trans.outClass) {
		oldScene.classList.add(trans.outClass);
	}

	setTimeout(function () {
		var content = _renderScene(tool._data, src);
		var wrapper = '<div class="qsb-scene' + (trans.inClass ? ' ' + trans.inClass : '') + '" data-scene="' + scene.id + '">' + content + '</div>';
		stage.innerHTML = wrapper;
		_translateSvg(stage, tool._data);

		// Let browser paint the initial state, then remove the in-class to trigger transition
		if (trans.inClass) {
			requestAnimationFrame(function () {
				requestAnimationFrame(function () {
					var sceneEl = stage.querySelector('.qsb-scene');
					if (sceneEl) sceneEl.classList.remove(trans.inClass);
				});
			});
		}

		_runAnimations(stage, src);

		// Start captions
		if (!tool.state.disableCaptions && src.view && src.view.captions) {
			_runCaptions(tool, src.view.captions, tool._data);
		}
	}, trans.outClass ? dur : 0);
}

// ============================================================
// CAPTIONS — timed or speech-sequenced explanatory text
//
// Two modes:
//   narrate: false (default) — captions appear at fixed `at` timestamps
//   narrate: true — each caption waits for the previous Q.Speech utterance
//       to finish, pauses `narratePause` ms, then shows and speaks the next
//
// When narrating, `at` values set the minimum delay from scene start
// (the caption won't appear before that time even if speech finishes early).
// This keeps captions synchronized with the element animations.
// ============================================================
function _clearCaptions(tool) {
	// Cancel pending timers
	if (tool._captionTimers) {
		tool._captionTimers.forEach(function (t) { clearTimeout(t); });
		tool._captionTimers = [];
	}
	// Cancel active speech
	if (tool._speechActive) {
		tool._speechActive = false;
		if (typeof speechSynthesis !== 'undefined') {
			try { speechSynthesis.cancel(); } catch (e) {}
		}
		if (Q.Speech && Q.Speech.stop) {
			try { Q.Speech.stop(); } catch (e) {}
		}
	}
	tool._captionSeq = -1; // invalidate any in-flight sequence
}

function _runCaptions(tool, captions, data) {
	_clearCaptions(tool);
	if (!captions || !captions.length) return;

	var stage = tool.$stage[0];
	var sceneEl = stage.querySelector('.qsb-scene-content');
	if (!sceneEl) return;

	var captionEl = document.createElement('div');
	captionEl.className = 'qsb-captions';
	var figure = sceneEl.querySelector('.qsb-figure');
	var body = sceneEl.querySelector('.qsb-body');
	if (body) sceneEl.insertBefore(captionEl, body);
	else if (figure) figure.parentNode.insertBefore(captionEl, figure.nextSibling);
	else sceneEl.appendChild(captionEl);

	var narrate = tool.state.narrate && _hasSpeech();
	var sceneStart = Date.now();

	// Assign a sequence id so we can abandon if the user navigates away
	var seq = ++tool._captionSeq || 0;
	tool._captionSeq = seq;

	if (narrate) {
		_runNarratedCaptions(tool, captions, data, captionEl, 0, sceneStart, seq);
	} else {
		_runTimedCaptions(tool, captions, data, captionEl, seq);
	}
}

/**
 * Fixed-timestamp mode: each caption appears at its `at` time
 */
function _runTimedCaptions(tool, captions, data, captionEl, seq) {
	captions.forEach(function (cap, idx) {
		var delay = cap.at || (idx * 1500);
		var timer = setTimeout(function () {
			if (tool._captionSeq !== seq) return; // scene changed
			_showCaption(captionEl, _captionText(cap, data));
		}, delay);
		tool._captionTimers.push(timer);
	});
}

/**
 * Speech-sequenced mode: show caption, speak it, wait for speech to end,
 * pause, then advance to the next caption.
 * Each caption still respects its `at` as a minimum delay from scene start.
 */
function _runNarratedCaptions(tool, captions, data, captionEl, idx, sceneStart, seq) {
	if (idx >= captions.length) return;
	if (tool._captionSeq !== seq) return; // scene changed

	var cap = captions[idx];
	var text = _captionText(cap, data);
	if (!text) {
		_runNarratedCaptions(tool, captions, data, captionEl, idx + 1, sceneStart, seq);
		return;
	}

	// Wait until `at` minimum time has elapsed
	var minDelay = cap.at || 0;
	var elapsed = Date.now() - sceneStart;
	var waitMs = Math.max(0, minDelay - elapsed);

	var timer = setTimeout(function () {
		if (tool._captionSeq !== seq) return;

		_showCaption(captionEl, text);
		tool._speechActive = true;

		_speak(_applySpeechReplacements(text, tool.state.speechReplacements), function onEnd() {
			tool._speechActive = false;
			if (tool._captionSeq !== seq) return;

			// Pause between captions
			var pauseTimer = setTimeout(function () {
				if (tool._captionSeq !== seq) return;
				_runNarratedCaptions(tool, captions, data, captionEl, idx + 1, sceneStart, seq);
			}, tool.state.narratePause);
			tool._captionTimers.push(pauseTimer);
		});
	}, waitMs);
	tool._captionTimers.push(timer);
}

/**
 * Apply pronunciation replacements for speech synthesis.
 * @param {string} text — raw text
 * @param {Object|null} replacements — word→spoken mapping
 * @returns {string} text with replacements applied
 */
function _applySpeechReplacements(text, replacements) {
	if (!replacements) return text;
	var keys = Object.keys(replacements);
	for (var i = 0; i < keys.length; i++) {
		text = text.split(keys[i]).join(replacements[keys[i]]);
	}
	return text;
}

/**
 * Speak text using Q.Speech if available, falling back to Web Speech API
 */
function _speak(text, onEnd) {
	// Try Q.Speech first (Qbix wrapper — handles language, rate, etc.)
	if (Q.Speech && Q.Speech.speak) {
		Q.Speech.speak(text, {
			onEnd: onEnd || function () {}
		});
		return;
	}

	// Fallback: raw Web Speech API
	if (typeof speechSynthesis !== 'undefined' && typeof SpeechSynthesisUtterance !== 'undefined') {
		var utter = new SpeechSynthesisUtterance(text);
		utter.onend = onEnd || function () {};
		utter.onerror = onEnd || function () {};
		speechSynthesis.speak(utter);
		return;
	}

	// No speech available — just fire onEnd immediately
	if (onEnd) setTimeout(onEnd, 0);
}

function _hasSpeech() {
	return (Q.Speech && Q.Speech.speak)
		|| (typeof speechSynthesis !== 'undefined' && typeof SpeechSynthesisUtterance !== 'undefined');
}

/**
 * Resolve caption text from its descriptor
 */
function _captionText(cap, data) {
	if (!cap) return '';
	// Q.Text array reference or plain string
	if (cap.text) return _resolveText(cap.text, data, '');
	// SVG key lookup
	if (cap.key) return _svgText(data, cap.key);
	return '';
}

/**
 * Display a caption with entrance animation
 */
function _showCaption(captionEl, text) {
	if (!text || !captionEl) return;
	captionEl.innerHTML = '<div class="qsb-caption qsb-caption-enter">' + _esc(text) + '</div>';
	requestAnimationFrame(function () {
		requestAnimationFrame(function () {
			var c = captionEl.querySelector('.qsb-caption');
			if (c) c.classList.remove('qsb-caption-enter');
		});
	});
}

// ============================================================
// SCENE RENDERER
// ============================================================
function _renderScene(data, src) {
	var html = '<div class="qsb-scene-content">';
	var title = _resolveText(src.title, data);
	var subtitle = _resolveText(src.subtitle, data);
	var body = _resolveText(src.body, data);

	if (title) html += '<h1 class="qsb-title qsb-anim">' + _esc(title) + '</h1>';
	if (subtitle) html += '<p class="qsb-subtitle qsb-anim">' + _esc(subtitle) + '</p>';
	if (src.view) {
		html += '<figure class="qsb-figure qsb-anim">' + _renderView(data, src.view) + '</figure>';
	}
	if (body) html += '<p class="qsb-body qsb-anim">' + _esc(body) + '</p>';
	html += '</div>';
	return html;
}

// ============================================================
// SVG VIEW RENDERER
// ============================================================
function _renderView(data, view) {
	var vb = view.viewBox || [500, 380];
	var inner = _defs() + _renderElements(data, view.elements || []);
	return '<svg viewBox="0 0 ' + vb[0] + ' ' + vb[1] + '" class="qsb-svg" role="img">' + inner + '</svg>';
}

function _defs() {
	var colors = { '': 'currentColor', '-accent': 'var(--qsb-accent)', '-green': 'var(--qsb-green)', '-red': 'var(--qsb-red)' };
	var d = '<defs>';
	for (var suffix in colors) {
		d += '<marker id="qsb-ah' + suffix + '" viewBox="0 0 10 7" refX="10" refY="3.5" ' +
			'markerWidth="8" markerHeight="6" orient="auto-start-reverse">' +
			'<polygon points="0 0,10 3.5,0 7" fill="' + colors[suffix] + '"/></marker>';
	}
	return d + '</defs>';
}

function _resolveColor(c) {
	if (!c) return 'currentColor';
	var map = {
		accent: 'var(--qsb-accent)', green: 'var(--qsb-green)', red: 'var(--qsb-red)',
		muted: 'var(--qsb-muted)', fg: 'var(--qsb-fg)', bg: 'var(--qsb-bg)',
		box: 'var(--qsb-box)', border: 'var(--qsb-border)',
		'accent-bg': 'var(--qsb-accent-bg)', 'green-bg': 'var(--qsb-green-bg)', 'red-bg': 'var(--qsb-red-bg)',
		white: '#fff', none: 'none'
	};
	return map[c] || c;
}

function _markerRef(color) {
	if (!color || color === 'currentColor') return 'url(#qsb-ah)';
	if (color === 'accent' || color === 'var(--qsb-accent)') return 'url(#qsb-ah-accent)';
	if (color === 'green' || color === 'var(--qsb-green)') return 'url(#qsb-ah-green)';
	if (color === 'red' || color === 'var(--qsb-red)') return 'url(#qsb-ah-red)';
	return 'url(#qsb-ah)';
}

function _renderElements(data, elements) {
	if (!elements || !elements.length) return '';
	var out = '';
	for (var i = 0; i < elements.length; i++) out += _renderEl(data, elements[i]);
	return out;
}

function _renderEl(data, element) {
	if (!element || !element.type) return '';
	var s = '';

	// Wrap with seq group (legacy) or animate group
	var anim = element.animate;
	var wrap = element.seq && !anim; // seq is legacy; animate supersedes it
	if (wrap) s += '<g class="qsb-seq">';

	// Wrap with animate data attribute
	var animAttr = '';
	if (anim) {
		var animData = typeof anim === 'string' ? { type: anim } : anim;
		animAttr = ' data-anim="' + _esc(JSON.stringify(animData)) + '"';
		s += '<g' + animAttr + '>';
	}

	// Helpers object for custom types
	var helpers = { resolveColor: _resolveColor, txNode: _txNode, svgText: _svgText, renderElements: _renderElements, esc: _esc, resolveText: _resolveText };

	if (_customTypes[element.type]) {
		s += _customTypes[element.type](data, element, helpers);
	} else {
		switch (element.type) {
			case 'person':   s += _elPerson(data, element); break;
			case 'server':   s += _elServer(data, element); break;
			case 'box':      s += _elBox(data, element); break;
			case 'shield':   s += _elShield(element); break;
			case 'lock':     s += _elLock(element); break;
			case 'circle':   s += _elCircle(element); break;
			case 'text':     s += _elText(data, element); break;
			case 'arrow':    s += _elArrow(element); break;
			case 'path':     s += _elPath(element); break;
			case 'rect':     s += _elRect(element); break;
			case 'line':     s += _elLine(element); break;
			case 'group':    s += _elGroup(data, element); break;
			case 'database': s += _elDatabase(data, element); break;
			case 'cloud':    s += _elCloud(data, element); break;
			case 'hexagon':  s += _elHexagon(data, element); break;
			case 'badge':    s += _elBadge(data, element); break;
			case 'progress': s += _elProgress(element); break;
			case 'divider':  s += _elDivider(element); break;
		}
	}

	if (anim) s += '</g>';
	if (wrap) s += '</g>';
	return s;
}

// ============================================================
// ELEMENT RENDERERS
// ============================================================

function _elPerson(data, element) {
	var c = _resolveColor(element.color);
	var s = '<g transform="translate(' + (element.x||0) + ',' + (element.y||0) + ')">' +
		'<circle cx="0" cy="-14" r="8" fill="none" stroke="' + c + '" stroke-width="1.5"/>' +
		'<line x1="0" y1="-6" x2="0" y2="10" stroke="' + c + '" stroke-width="1.5"/>' +
		'<line x1="-10" y1="0" x2="10" y2="0" stroke="' + c + '" stroke-width="1.5"/>' +
		'<line x1="0" y1="10" x2="-7" y2="22" stroke="' + c + '" stroke-width="1.5"/>' +
		'<line x1="0" y1="10" x2="7" y2="22" stroke="' + c + '" stroke-width="1.5"/></g>';
	if (element.label) s += _txNode(data, element.x||0, (element.y||0)+36, element.label, element.labelSize||10, c, element.labelDelay||0);
	return s;
}

function _elServer(data, element) {
	var w = element.w||70, h = element.h||70, f = _resolveColor(element.fill||'box'), b = _resolveColor(element.stroke||'border');
	return '<g transform="translate(' + (element.x||0) + ',' + (element.y||0) + ')">' +
		'<rect width="'+w+'" height="'+h+'" rx="4" fill="'+f+'" stroke="'+b+'" stroke-width="1.5"/>' +
		'<line x1="0" y1="'+(h*0.33)+'" x2="'+w+'" y2="'+(h*0.33)+'" stroke="'+b+'" stroke-width="0.5"/>' +
		'<line x1="0" y1="'+(h*0.66)+'" x2="'+w+'" y2="'+(h*0.66)+'" stroke="'+b+'" stroke-width="0.5"/>' +
		'<circle cx="'+(w-8)+'" cy="'+(h*0.17)+'" r="2.5" fill="'+_resolveColor('green')+'"/>' +
		'<circle cx="'+(w-8)+'" cy="'+(h*0.5)+'" r="2.5" fill="'+_resolveColor('green')+'"/>' +
		'<circle cx="'+(w-8)+'" cy="'+(h*0.83)+'" r="2.5" fill="'+_resolveColor('accent')+'"/></g>';
}

function _elBox(data, element) {
	var r = element.r||6, x = element.x||0, y = element.y||0, w = element.w||100, h = element.h||60;
	var s = '<rect x="'+x+'" y="'+y+'" width="'+w+'" height="'+h+'" rx="'+r+'" fill="'+_resolveColor(element.fill||'box')+
		'" stroke="'+_resolveColor(element.stroke||'border')+'" stroke-width="1.5"'+(element.opacity!=null?' opacity="'+element.opacity+'"':'')+'/>';
	if (element.labels) element.labels.forEach(function(lbl) {
		s += _txNode(data, x+w/2, y+(lbl.dy||0), lbl.key, lbl.size||10, _resolveColor(lbl.color), lbl.delay||0, lbl.anchor||'middle');
	});
	return s;
}

function _elShield(element) {
	var c = _resolveColor(element.color||'accent');
	return '<g transform="translate('+(element.x||0)+','+(element.y||0)+') scale('+(element.scale||1)+')">' +
		'<path d="M0,-18 L14,-10 L14,6 C14,14 0,22 0,22 C0,22 -14,14 -14,6 L-14,-10 Z" fill="'+c+'" opacity="0.15" stroke="'+c+'" stroke-width="1.5"/>' +
		'<polyline points="-5,2 -1,8 7,-4" fill="none" stroke="'+c+'" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></g>';
}

function _elLock(element) {
	var c = _resolveColor(element.color||'accent');
	return '<g transform="translate('+(element.x||0)+','+(element.y||0)+')">' +
		'<rect x="-8" y="0" width="16" height="12" rx="2" fill="'+c+'" opacity="0.8"/>' +
		'<path d="M-5,0 L-5,-6 A5,5 0 0,1 5,-6 L5,0" fill="none" stroke="'+c+'" stroke-width="2"/></g>';
}

function _elCircle(element) {
	return '<circle cx="'+(element.cx||0)+'" cy="'+(element.cy||0)+'" r="'+(element.r||6)+
		'" fill="'+_resolveColor(element.fill||'accent')+'"'+
		(element.stroke?' stroke="'+_resolveColor(element.stroke)+'"':'')+
		(element.opacity!=null?' opacity="'+element.opacity+'"':'')+
		(element.pulse?' class="qsb-pulse"':'')+'/>';
}

function _elText(data, element) {
	return _txNode(data, element.x||0, element.y||0, element.key||'', element.size||11, _resolveColor(element.color), element.delay||0, element.anchor||'middle');
}

function _elArrow(element) {
	var c = _resolveColor(element.color||'muted'), marker = element.marker===false?'':' marker-end="'+_markerRef(element.color)+'"';
	var cls = element.draw?' class="qsb-draw-path"':'', dash = element.dashed?' stroke-dasharray="4,3"':'', sw = ' stroke-width="'+(element.strokeWidth||1.5)+'"';
	if (element.d) return '<path d="'+element.d+'" fill="none" stroke="'+c+'"'+sw+dash+cls+marker+'/>';
	var f = element.from||[0,0], t = element.to||[0,0];
	return '<line x1="'+f[0]+'" y1="'+f[1]+'" x2="'+t[0]+'" y2="'+t[1]+'" stroke="'+c+'"'+sw+dash+cls+marker+'/>';
}

function _elPath(element) {
	return '<path d="'+(element.d||'')+'" fill="'+_resolveColor(element.fill||'none')+'" stroke="'+_resolveColor(element.stroke||'muted')+
		'" stroke-width="'+(element.strokeWidth||1.5)+'"'+(element.dashed?' stroke-dasharray="4,3"':'')+(element.draw?' class="qsb-draw-path"':'')+
		(element.marker?' marker-end="'+_markerRef(element.stroke)+'"':'')+(element.opacity!=null?' opacity="'+element.opacity+'"':'')+'/>';
}

function _elRect(element) {
	return '<rect x="'+(element.x||0)+'" y="'+(element.y||0)+'" width="'+(element.w||40)+'" height="'+(element.h||8)+
		'" rx="'+(element.r||0)+'" fill="'+_resolveColor(element.fill||'accent')+'"'+
		(element.stroke?' stroke="'+_resolveColor(element.stroke)+'" stroke-width="1"':'')+
		(element.opacity!=null?' opacity="'+element.opacity+'"':'')+'/>';
}

function _elLine(element) {
	return '<line x1="'+(element.x1||0)+'" y1="'+(element.y1||0)+'" x2="'+(element.x2||0)+'" y2="'+(element.y2||0)+
		'" stroke="'+_resolveColor(element.stroke||'border')+'" stroke-width="'+(element.strokeWidth||1)+'"'+
		(element.dashed?' stroke-dasharray="4,3"':'')+'/>';
}

function _elGroup(data, element) {
	var attrs = '';
	if (element.transform) attrs += ' transform="'+element.transform+'"';
	if (element.opacity != null) attrs += ' opacity="'+element.opacity+'"';
	return '<g'+attrs+'>' + _renderElements(data, element.children||[]) + '</g>';
}

function _elDatabase(data, element) {
	var x=element.x||0, y=element.y||0, w=element.w||80, h=element.h||60, rx=w/2, ry=Math.min(15,h*0.25), cx=x+rx;
	var f=_resolveColor(element.fill||'accent-bg'), st=_resolveColor(element.stroke||'accent');
	var s = '<ellipse cx="'+cx+'" cy="'+y+'" rx="'+rx+'" ry="'+ry+'" fill="'+f+'" stroke="'+st+'" stroke-width="1.5"/>' +
		'<rect x="'+x+'" y="'+y+'" width="'+w+'" height="'+h+'" fill="'+f+'"/>' +
		'<line x1="'+x+'" y1="'+y+'" x2="'+x+'" y2="'+(y+h)+'" stroke="'+st+'" stroke-width="1.5"/>' +
		'<line x1="'+(x+w)+'" y1="'+y+'" x2="'+(x+w)+'" y2="'+(y+h)+'" stroke="'+st+'" stroke-width="1.5"/>' +
		'<ellipse cx="'+cx+'" cy="'+(y+h)+'" rx="'+rx+'" ry="'+ry+'" fill="'+f+'" stroke="'+st+'" stroke-width="1.5"/>';
	if (element.label) s += _txNode(data, cx, y+h/2+4, element.label, element.labelSize||10, _resolveColor(element.labelColor||'accent'), element.labelDelay||0);
	return s;
}

function _elCloud(data, element) {
	var x=element.x||0, y=element.y||0, w=element.w||100, h=element.h||60;
	var d = 'M'+(x+w*0.25)+','+(y+h)+' C'+(x-w*0.05)+','+(y+h)+' '+(x-w*0.05)+','+(y+h*0.4)+' '+(x+w*0.2)+','+(y+h*0.4)+
		' C'+(x+w*0.15)+','+(y+h*0.1)+' '+(x+w*0.35)+','+y+' '+(x+w*0.5)+','+(y+h*0.15)+
		' C'+(x+w*0.6)+','+(y-h*0.05)+' '+(x+w*0.85)+','+(y+h*0.05)+' '+(x+w*0.85)+','+(y+h*0.35)+
		' C'+(x+w*1.05)+','+(y+h*0.35)+' '+(x+w*1.05)+','+(y+h)+' '+(x+w*0.75)+','+(y+h)+' Z';
	var s = '<path d="'+d+'" fill="'+_resolveColor(element.fill||'box')+'" stroke="'+_resolveColor(element.stroke||'border')+'" stroke-width="1.5"/>';
	if (element.label) s += _txNode(data, x+w/2, y+h*0.6, element.label, element.labelSize||10, _resolveColor(element.labelColor), element.labelDelay||0);
	return s;
}

function _elHexagon(data, element) {
	var cx=element.x||0, cy=element.y||0, r=element.r||30, pts=[];
	for (var i=0; i<6; i++) { var a=(Math.PI/3)*i-Math.PI/2; pts.push((cx+r*Math.cos(a)).toFixed(1)+','+(cy+r*Math.sin(a)).toFixed(1)); }
	var s = '<polygon points="'+pts.join(' ')+'" fill="'+_resolveColor(element.fill||'accent-bg')+'" stroke="'+_resolveColor(element.stroke||'accent')+'" stroke-width="1.5"'+
		(element.opacity!=null?' opacity="'+element.opacity+'"':'')+'/>';
	if (element.label) s += _txNode(data, cx, cy+4, element.label, element.labelSize||10, _resolveColor(element.labelColor||'accent'), element.labelDelay||0);
	return s;
}

function _elBadge(data, element) {
	var x=element.x||0, y=element.y||0, key=element.key||'', txt=_svgText(data,key), size=element.size||9;
	var w=txt.length*size*0.6+16, h=size+10;
	return '<rect x="'+(x-w/2)+'" y="'+(y-h/2)+'" width="'+w+'" height="'+h+'" rx="'+(h/2)+'" fill="'+_resolveColor(element.fill||'green-bg')+'"/>'+
		_txNode(data, x, y+size*0.35, key, size, _resolveColor(element.color||'green'), element.delay||0);
}

function _elProgress(element) {
	var x=element.x||0, y=element.y||0, w=element.w||120, h=element.h||8, pct=Math.max(0,Math.min(100,element.value||0));
	return '<rect x="'+x+'" y="'+y+'" width="'+w+'" height="'+h+'" rx="'+(h/2)+'" fill="'+_resolveColor(element.trackColor||'border')+'"/>'+
		'<rect x="'+x+'" y="'+y+'" width="'+(w*pct/100)+'" height="'+h+'" rx="'+(h/2)+'" fill="'+_resolveColor(element.fill||'accent')+'"/>';
}

function _elDivider(element) {
	return '<line x1="'+(element.x||0)+'" y1="'+(element.y||0)+'" x2="'+((element.x||0)+(element.w||400))+'" y2="'+(element.y||0)+
		'" stroke="'+_resolveColor(element.stroke||'border')+'" stroke-width="'+(element.strokeWidth||0.5)+'"'+(element.dashed?' stroke-dasharray="4,3"':'')+'/>';
}

function _txNode(data, x, y, key, size, fill, delay, anchor) {
	if (!key) return '';
	var txt = _svgText(data, key);
	anchor = anchor || 'middle';
	var style = 'font-size:'+size+'px;text-anchor:'+anchor+';';
	if (delay > 0) style += 'opacity:0;animation:qsb-fadein 0.6s ease '+delay+'ms forwards;';
	return '<text x="'+x+'" y="'+y+'" fill="'+(fill||'currentColor')+'" data-t="'+_esc(key)+'" style="'+style+'">'+_esc(txt)+'</text>';
}

// ============================================================
// ANIMATIONS — processes both legacy classes and animate presets
// ============================================================
function _runAnimations(stage, src) {
	// Legacy: .qsb-anim fade-up stagger
	var anims = stage.querySelectorAll('.qsb-anim');
	for (var i = 0; i < anims.length; i++) {
		(function (element, idx) {
			element.style.opacity = '0'; element.style.transform = 'translateY(20px)';
			setTimeout(function () {
				element.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
				element.style.opacity = '1'; element.style.transform = 'translateY(0)';
			}, 80 + idx * 120);
		})(anims[i], i);
	}

	// Legacy: .qsb-draw-path stroke draw
	var paths = stage.querySelectorAll('.qsb-draw-path');
	for (var j = 0; j < paths.length; j++) {
		(function (path) {
			try {
				var len = path.getTotalLength();
				path.style.strokeDasharray = len; path.style.strokeDashoffset = len;
				setTimeout(function () {
					path.style.transition = 'stroke-dashoffset 1.2s ease-in-out'; path.style.strokeDashoffset = '0';
				}, 350);
			} catch (e) {}
		})(paths[j]);
	}

	// Legacy: .qsb-seq scale-in stagger
	var seqs = stage.querySelectorAll('.qsb-seq');
	for (var k = 0; k < seqs.length; k++) {
		(function (element, idx) {
			element.style.opacity = '0'; element.style.transform = 'scale(0.85)';
			setTimeout(function () {
				element.style.transition = 'opacity 0.5s ease, transform 0.5s cubic-bezier(0.34,1.56,0.64,1)';
				element.style.opacity = '1'; element.style.transform = 'scale(1)';
			}, 500 + idx * 250);
		})(seqs[k], k);
	}

	// Legacy: .qsb-pulse
	var pulses = stage.querySelectorAll('.qsb-pulse');
	for (var p = 0; p < pulses.length; p++) pulses[p].style.animation = 'qsb-pulse 2s ease-in-out infinite';

	// New: data-anim preset system
	var animEls = stage.querySelectorAll('[data-anim]');
	for (var a = 0; a < animEls.length; a++) {
		(function (element, idx) {
			var animData;
			try { animData = JSON.parse(element.getAttribute('data-anim')); } catch(e) { return; }
			var presetName = animData.type || 'fade-in';
			var preset = PRESETS[presetName];
			if (!preset) return;

			var delay = animData.delay || (idx * 200);
			var duration = animData.duration || preset.duration || 500;
			var easing = animData.easing || preset.easing || 'ease';

			if (preset.special === 'draw') {
				// Path draw on child paths
				var childPaths = element.querySelectorAll('path, line, polyline');
				childPaths.forEach(function (p) {
					try {
						var len = p.getTotalLength();
						p.style.strokeDasharray = len; p.style.strokeDashoffset = len;
						setTimeout(function () {
							p.style.transition = 'stroke-dashoffset ' + duration + 'ms ' + easing;
							p.style.strokeDashoffset = '0';
						}, delay);
					} catch(e) {}
				});
				return;
			}

			if (preset.special === 'pulse' || preset.special === 'glow') {
				setTimeout(function () {
					element.style.animation = 'qsb-pulse ' + duration + 'ms ease-in-out infinite';
				}, delay);
				return;
			}

			// Standard property animation
			var props = preset.props;
			if (!props) return;

			// Set initial state
			for (var prop in props) {
				element.style[prop] = props[prop][0];
			}

			setTimeout(function () {
				var transProps = [];
				for (var prop in props) transProps.push(prop + ' ' + duration + 'ms ' + easing);
				element.style.transition = transProps.join(', ');
				for (var prop in props) element.style[prop] = props[prop][1];
			}, delay);
		})(animEls[a], a);
	}
}

})(Q, Q.jQuery);
