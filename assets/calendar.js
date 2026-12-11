/* Lucuma Calendar · front-end (sin dependencias) */
(function () {
	'use strict';

	var C = window.LucumaCalendar || {};
	var TZ = (Intl.DateTimeFormat().resolvedOptions().timeZone) || '';
	var LOCALE = document.documentElement.lang || 'es';
	var DAY = 864e5;

	function fmt(o) { return new Intl.DateTimeFormat(LOCALE, o); }
	var fTime = fmt({ hour: 'numeric', minute: '2-digit' });
	var fDay = fmt({ weekday: 'long', day: 'numeric', month: 'long' });
	var fMonth = fmt({ month: 'long', year: 'numeric' });
	var fWeek = fmt({ weekday: 'short' });

	function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
	function url(path) { return C.rest + path.replace('?', C.rest.indexOf('?') > -1 ? '&' : '?'); }

	/* ---------- Google Tag Manager ---------- */
	function track(event, data) {
		window.dataLayer = window.dataLayer || [];
		var o = { event: event };
		for (var k in data) { if (Object.prototype.hasOwnProperty.call(data, k)) o[k] = data[k]; }
		window.dataLayer.push(o);
	}

	var ICON_L = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	var ICON_R = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	var TEMPLATE =
		'<div class="lc-card">' +
		'<aside class="lc-info">' +
		'<p class="lc-eyebrow">Agenda una reunión</p>' +
		'<h3 class="lc-title"></h3>' +
		'<div class="lc-sv" hidden><p class="lc-sv-name"></p><p class="lc-sv-price"></p></div>' +
		'<ul class="lc-facts">' +
		'<li class="lc-f-dur" hidden><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span></span></li>' +
		'<li class="lc-f-meet" hidden><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 10l5-3v10l-5-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><span>Videollamada por Google Meet</span></li>' +
		'<li class="lc-f-tz"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18" fill="none" stroke="currentColor" stroke-width="2"/></svg><span></span></li>' +
		'</ul>' +
		'<p class="lc-desc"></p>' +
		'</aside>' +
		'<div class="lc-main">' +
		'<div class="lc-step-svc">' +
		'<h4 class="lc-step-title"></h4>' +
		'<div class="lc-svc-list" role="list"></div>' +
		'</div>' +
		'<div class="lc-pick">' +
		'<button type="button" class="lc-back lc-to-svc" hidden>' + ICON_L + '<span>Cambiar servicio</span></button>' +
		'<div class="lc-pick-grid">' +
		'<div class="lc-calendar">' +
		'<div class="lc-head"><strong class="lc-month" aria-live="polite"></strong>' +
		'<div class="lc-navs"><button type="button" class="lc-nav lc-prev" aria-label="Mes anterior">' + ICON_L + '</button>' +
		'<button type="button" class="lc-nav lc-next" aria-label="Mes siguiente">' + ICON_R + '</button></div></div>' +
		'<div class="lc-week"></div>' +
		'<div class="lc-grid"></div>' +
		'<p class="lc-status" aria-live="polite"></p>' +
		'</div>' +
		'<div class="lc-times"><p class="lc-day-label"></p><div class="lc-slot-list"></div></div>' +
		'</div>' +
		'</div>' +
		'<form class="lc-form" hidden novalidate>' +
		'<button type="button" class="lc-back lc-to-pick">' + ICON_L + '<span>Cambiar horario</span></button>' +
		'<p class="lc-chosen"></p>' +
		'<div class="lc-fields"></div>' +
		'<div class="lc-hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>' +
		'<p class="lc-error" role="alert"></p>' +
		'<button type="submit" class="lc-submit">Confirmar reunión</button>' +
		'</form>' +
		'<div class="lc-done" hidden>' +
		'<div class="lc-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>' +
		'<h4>Reunión agendada</h4>' +
		'<p class="lc-done-svc"></p>' +
		'<p class="lc-done-when"></p>' +
		'<p class="lc-done-msg"></p>' +
		'<a class="lc-done-meet" hidden target="_blank" rel="noopener">Abrir enlace de Google Meet</a>' +
		'</div>' +
		'</div>' +
		'</div>';

	function init(root) {
		if (root.dataset.lcReady) return;
		root.dataset.lcReady = '1';
		root.innerHTML = TEMPLATE;

		var $ = function (s) { return root.querySelector(s); };
		var title = root.dataset.title || '';

		var baseDesc = root.dataset.description || '';
		var services = C.services && C.services.length ? C.services : [{ id: '', name: title, desc: '', duration: C.duration, price: '' }];
		var preset = root.dataset.service || '';
		var fixed = null;
		services.forEach(function (sv) { if (preset && sv.id === preset) fixed = sv; });
		var many = !fixed && services.length > 1;

		$('.lc-title').textContent = title;
		$('.lc-desc').textContent = baseDesc;
		$('.lc-f-meet').hidden = !C.meet;
		$('.lc-f-tz span').textContent = 'Horarios en tu zona: ' + TZ.replace(/_/g, ' ');
		$('.lc-step-title').textContent = C.servicesTitle || '¿Qué te interesa?';
		$('.lc-to-svc').hidden = !many;

		// Lista de servicios.
		var svcList = $('.lc-svc-list');
		services.forEach(function (sv) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'lc-svc';
			b.setAttribute('role', 'listitem');
			b.dataset.id = sv.id;
			var h = document.createElement('span'); h.className = 'lc-svc-name'; h.textContent = sv.name;
			var m = document.createElement('span'); m.className = 'lc-svc-meta';
			m.textContent = sv.duration + ' min' + (sv.price ? ' · ' + sv.price : '');
			b.appendChild(h); b.appendChild(m);
			if (sv.desc) { var d = document.createElement('span'); d.className = 'lc-svc-desc'; d.textContent = sv.desc; b.appendChild(d); }
			var arrow = document.createElement('span'); arrow.className = 'lc-svc-go'; arrow.innerHTML = ICON_R; b.appendChild(arrow);
			svcList.appendChild(b);
		});
		// Campos del formulario (configurables en el panel).
		var FIELDS = C.fields && C.fields.length ? C.fields : [
			{ id: 'name', type: 'text', label: 'Nombre', required: true },
			{ id: 'email', type: 'email', label: 'Correo', required: true },
			{ id: 'phone', type: 'tel', label: 'Teléfono / WhatsApp', required: !!C.phoneRequired },
			{ id: 'notes', type: 'textarea', label: '¿Algo que debamos saber?', required: false }
		];
		var AUTO = { name: 'name', email: 'email', phone: 'tel' };
		var fbox = $('.lc-fields');
		FIELDS.forEach(function (f) {
			var wrap = document.createElement('label');
			wrap.className = 'lc-field lc-field-' + f.type;
			var lbl = document.createElement('span');
			lbl.className = 'lc-lbl';
			lbl.textContent = f.label + ' ';
			if (!f.required && f.type !== 'checkbox') {
				var o = document.createElement('span'); o.className = 'lc-opt'; o.textContent = '(opcional)'; lbl.appendChild(o);
			}
			var el;
			if (f.type === 'textarea') {
				el = document.createElement('textarea'); el.rows = 3; el.maxLength = 2000;
			} else if (f.type === 'select') {
				el = document.createElement('select');
				var ph = document.createElement('option'); ph.value = ''; ph.textContent = f.placeholder || 'Elige una opción'; el.appendChild(ph);
				(f.options || []).forEach(function (v) { var op = document.createElement('option'); op.value = v; op.textContent = v; el.appendChild(op); });
			} else {
				el = document.createElement('input');
				el.type = f.type === 'checkbox' ? 'checkbox' : (f.type === 'email' ? 'email' : (f.type === 'tel' ? 'tel' : 'text'));
				if (f.type !== 'checkbox') el.maxLength = f.id === 'name' ? 120 : 300;
				if (f.value) el.value = f.value;
			}
			el.name = 'lcf_' + f.id;
			el.dataset.field = f.id;
			if (f.required) el.required = true;
			if (f.placeholder && f.type !== 'select' && f.type !== 'checkbox') el.placeholder = f.placeholder;
			if (AUTO[f.id]) el.autocomplete = AUTO[f.id];
			if (f.type === 'checkbox') { wrap.appendChild(el); wrap.appendChild(lbl); }
			else { wrap.appendChild(lbl); wrap.appendChild(el); }
			fbox.appendChild(wrap);
		});

		// Cabecera de días (semana empieza en lunes).
		var week = $('.lc-week');
		for (var i = 0; i < 7; i++) {
			var w = document.createElement('span');
			w.textContent = cap(fWeek.format(new Date(2024, 0, 1 + i)).replace('.', ''));
			week.appendChild(w);
		}

		var now = new Date();
		var minMonth = new Date(now.getFullYear(), now.getMonth(), 1);
		var lastDay = new Date(now.getTime() + C.maxDays * DAY);
		var maxMonth = new Date(lastDay.getFullYear(), lastDay.getMonth(), 1);

		var state = { month: minMonth, byDay: {}, cache: {}, day: null, slot: null, busy: false, sv: null, auto: true };
		var base = { lc_meeting: title };

		function show(step) {
			$('.lc-step-svc').hidden = step !== 'svc';
			$('.lc-pick').hidden = step !== 'pick';
			$('.lc-form').hidden = step !== 'form';
			$('.lc-done').hidden = step !== 'done';
			root.dataset.step = step;
		}

		function useService(sv, byUser) {
			var changed = !state.sv || state.sv.id !== sv.id;
			state.sv = sv;
			base = { lc_meeting: title, lc_service: sv.id, lc_service_name: sv.name, lc_duration: sv.duration };
			$('.lc-sv').hidden = !many;
			$('.lc-sv-name').textContent = sv.name;
			$('.lc-sv-price').textContent = sv.price || '';
			$('.lc-sv-price').hidden = !sv.price;
			$('.lc-f-dur').hidden = false;
			$('.lc-f-dur span').textContent = sv.duration + ' minutos';
			$('.lc-desc').textContent = sv.desc || baseDesc;
			if (byUser) track('lucuma_calendar_service_select', base);
			show('pick');
			if (changed) {
				state.day = null;
				state.month = minMonth;
				state.auto = true;
				load();
			}
		}

		function chooseService() {
			show('svc');
			$('.lc-sv').hidden = true;
			$('.lc-f-dur').hidden = true;
			$('.lc-desc').textContent = baseDesc;
		}

		function status(msg) { $('.lc-status').textContent = msg || ''; }

		function load(force) {
			var m = state.month;
			var key = (state.sv ? state.sv.id : '') + '|' + ymd(m);
			var from = m;
			var to = new Date(m.getFullYear(), m.getMonth() + 1, 0);

			$('.lc-month').textContent = cap(fMonth.format(m));
			$('.lc-prev').disabled = m <= minMonth;
			$('.lc-next').disabled = m >= maxMonth;

			if (!force && state.cache[key]) { return render(state.cache[key]); }

			root.classList.add('lc-loading');
			status('Cargando horarios…');
			var svq = state.sv && state.sv.id ? '&service=' + encodeURIComponent(state.sv.id) : '';
			fetch(url('availability?from=' + ymd(from) + '&to=' + ymd(to) + svq), { credentials: 'same-origin' })
				.then(function (r) { return r.json().then(function (j) { if (!r.ok) throw j; return j; }); })
				.then(function (j) {
					var by = {};
					(j.slots || []).forEach(function (iso) {
						var k = ymd(new Date(iso));
						(by[k] = by[k] || []).push(iso);
					});
					state.cache[key] = by;
					if ((state.sv ? state.sv.id : '') + '|' + ymd(state.month) === key) render(by);
				})
				.catch(function (e) {
					status((e && e.message) || 'No pudimos cargar la agenda. Intenta de nuevo en un momento.');
					track('lucuma_calendar_error', Object.assign({ lc_error: 'availability' }, base));
				})
				.then(function () { root.classList.remove('lc-loading'); });
		}

		function render(by) {
			state.byDay = by;
			var m = state.month;
			var grid = $('.lc-grid');
			grid.innerHTML = '';
			var lead = (m.getDay() + 6) % 7;
			for (var i = 0; i < lead; i++) grid.appendChild(document.createElement('span'));

			var days = new Date(m.getFullYear(), m.getMonth() + 1, 0).getDate();
			var first = null;
			for (var d = 1; d <= days; d++) {
				var date = new Date(m.getFullYear(), m.getMonth(), d);
				var k = ymd(date);
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'lc-day';
				b.textContent = d;
				b.dataset.day = k;
				if (k === ymd(now)) b.classList.add('lc-today');
				if (by[k]) {
					b.classList.add('lc-has');
					b.setAttribute('aria-label', cap(fDay.format(date)) + ', ' + by[k].length + ' horarios');
					if (!first) first = k;
				} else {
					b.disabled = true;
				}
				grid.appendChild(b);
			}

			if (!first && state.auto && m < maxMonth) {
				state.month = new Date(m.getFullYear(), m.getMonth() + 1, 1);
				return load();
			}
			state.auto = false;

			if (first) {
				status('');
				selectDay(by[state.day] ? state.day : first, false);
			} else {
				status(m >= maxMonth ? 'No quedan horarios disponibles.' : 'No hay horarios este mes. Prueba el siguiente.');
				$('.lc-day-label').textContent = '';
				$('.lc-slot-list').innerHTML = '';
				state.day = null;
			}
		}

		function selectDay(k, byUser) {
			state.day = k;
			root.querySelectorAll('.lc-day').forEach(function (b) {
				var on = b.dataset.day === k;
				b.classList.toggle('lc-selected', on);
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			var parts = k.split('-');
			$('.lc-day-label').textContent = cap(fDay.format(new Date(+parts[0], parts[1] - 1, +parts[2])));
			var list = $('.lc-slot-list');
			list.innerHTML = '';
			(state.byDay[k] || []).forEach(function (iso) {
				var s = document.createElement('button');
				s.type = 'button';
				s.className = 'lc-slot';
				s.dataset.start = iso;
				s.textContent = fTime.format(new Date(iso));
				list.appendChild(s);
			});
			if (byUser) {
				track('lucuma_calendar_date_select', Object.assign({ lc_date: k }, base));
				if (window.matchMedia('(max-width: 640px)').matches) $('.lc-times').scrollIntoView({ behavior: 'smooth', block: 'start' });
			}
		}

		function selectSlot(iso) {
			state.slot = iso;
			var st = new Date(iso);
			var en = new Date(st.getTime() + state.sv.duration * 60000);
			$('.lc-chosen').textContent = (many ? state.sv.name + ' · ' : '') + cap(fDay.format(st)) + ' · ' + fTime.format(st) + ' – ' + fTime.format(en);
			$('.lc-error').textContent = '';
			show('form');
			track('lucuma_calendar_slot_select', Object.assign({ lc_date: state.day, lc_slot: iso }, base));
			var first = $('.lc-fields input, .lc-fields textarea, .lc-fields select');
			if (first) first.focus({ preventScroll: true });
		}

		function submit(ev) {
			ev.preventDefault();
			if (state.busy) return;
			var f = $('.lc-form');
			var err = $('.lc-error');
			var F = function (n) { return f.querySelector('[name="' + n + '"]'); };
			var answers = {};
			var invalid = null;
			FIELDS.forEach(function (fd) {
				var el = f.querySelector('[data-field="' + fd.id + '"]');
				if (!el) return;
				var v = fd.type === 'checkbox' ? (el.checked ? '1' : '') : el.value.trim();
				answers[fd.id] = v;
				if (invalid) return;
				if (fd.required && !v) invalid = { el: el, msg: fd.type === 'checkbox' ? 'Marca la casilla: ' + fd.label : 'Completa: ' + fd.label };
				else if (fd.type === 'email' && v && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) invalid = { el: el, msg: 'Escribe un correo válido.' };
			});
			if (invalid) { err.textContent = invalid.msg; invalid.el.focus(); return; }
			var data = {
				service: state.sv.id,
				start: state.slot,
				name: answers.name || '',
				email: answers.email || '',
				phone: answers.phone || '',
				notes: answers.notes || '',
				fields: answers,
				website: F('website').value,
				tz: TZ,
				source: location.href.split('#')[0]
			};
			err.textContent = '';
			state.busy = true;
			var btn = $('.lc-submit');
			btn.disabled = true;
			btn.textContent = 'Agendando…';
			track('lucuma_calendar_submit', Object.assign({ lc_slot: data.start }, base));

			fetch(url('book'), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify(data)
			})
				.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
				.then(function (res) {
					if (!res.ok || !res.j.ok) {
						var e = new Error((res.j && res.j.message) || 'No se pudo agendar. Intenta de nuevo.');
						e.status = res.status; e.code = res.j && res.j.code;
						throw e;
					}
					done(res.j, data);
				})
				.catch(function (e) {
					err.textContent = e.message || 'No se pudo agendar. Intenta de nuevo.';
					track('lucuma_calendar_error', Object.assign({ lc_error: e.code || 'book' }, base));
					if (e.status === 409) {
						state.cache = {};
						load(true);
						setTimeout(function () { show('pick'); status(e.message); }, 1800);
					}
				})
				.then(function () {
					state.busy = false;
					btn.disabled = false;
					btn.textContent = 'Confirmar reunión';
				});
		}

		function done(j, data) {
			var st = new Date(j.start);
			$('.lc-done-svc').textContent = state.sv.name;
			$('.lc-done-when').textContent = cap(fDay.format(st)) + ' · ' + fTime.format(st);
			$('.lc-done-msg').textContent = C.successMsg || '';
			if (j.meet_link) { var a = $('.lc-done-meet'); a.href = j.meet_link; a.hidden = false; }
			show('done');

			var ev = Object.assign({
				lc_booking_id: j.booking_id,
				lc_date: ymd(st),
				lc_slot: j.start
			}, base);
			if (C.gtmUserData) ev.user_data = { email: data.email, phone_number: data.phone || undefined };

			if (C.redirect) {
				var gone = false;
				var go = function () { if (!gone) { gone = true; location.href = C.redirect; } };
				ev.eventCallback = go;
				ev.eventTimeout = 2000;
				setTimeout(go, 2500);
			}
			track('lucuma_calendar_booked', ev);
		}

		// Eventos de UI.
		$('.lc-prev').addEventListener('click', function () {
			state.auto = false;
			state.month = new Date(state.month.getFullYear(), state.month.getMonth() - 1, 1);
			load();
		});
		$('.lc-next').addEventListener('click', function () {
			state.auto = false;
			state.month = new Date(state.month.getFullYear(), state.month.getMonth() + 1, 1);
			load();
		});
		$('.lc-grid').addEventListener('click', function (e) {
			var b = e.target.closest('.lc-day');
			if (b && !b.disabled) selectDay(b.dataset.day, true);
		});
		$('.lc-slot-list').addEventListener('click', function (e) {
			var b = e.target.closest('.lc-slot');
			if (b) selectSlot(b.dataset.start);
		});
		$('.lc-to-pick').addEventListener('click', function () { show('pick'); });
		$('.lc-to-svc').addEventListener('click', chooseService);
		svcList.addEventListener('click', function (e) {
			var b = e.target.closest('.lc-svc');
			if (!b) return;
			services.forEach(function (sv) { if (sv.id === b.dataset.id) useService(sv, true); });
		});
		$('.lc-form').addEventListener('submit', submit);

		// Vista (una vez, cuando el bloque entra en pantalla).
		var viewed = false;
		var fireView = function () { if (!viewed) { viewed = true; track('lucuma_calendar_view', base); } };
		if ('IntersectionObserver' in window) {
			var io = new IntersectionObserver(function (en) {
				if (en.some(function (x) { return x.isIntersecting; })) { fireView(); io.disconnect(); }
			}, { threshold: 0.3 });
			io.observe(root);
		} else {
			fireView();
		}

		if (many) chooseService();
		else useService(fixed || services[0], false);
	}

	function boot() { document.querySelectorAll('.lucuma-cal').forEach(init); }
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
