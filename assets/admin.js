/* Lucuma Calendar · panel de ajustes */
(function () {
	'use strict';
	var root = document.querySelector('.lc-admin');
	if (!root) return;
	root.classList.add('lc-js');

	var $ = function (s, el) { return (el || root).querySelector(s); };
	var $$ = function (s, el) { return Array.prototype.slice.call((el || root).querySelectorAll(s)); };

	/* ---------- Pestañas ---------- */
	var tabs = $$('[data-lc-tab]');
	function openTab(k) {
		if (!$('[data-lc-panel="' + k + '"]')) k = tabs[0].dataset.lcTab;
		tabs.forEach(function (t) { t.classList.toggle('nav-tab-active', t.dataset.lcTab === k); });
		$$('[data-lc-panel]').forEach(function (p) { p.hidden = p.dataset.lcPanel !== k; });
		try { sessionStorage.setItem('lcTab', k); } catch (e) {}
	}
	tabs.forEach(function (t) {
		t.addEventListener('click', function (e) {
			e.preventDefault();
			openTab(t.dataset.lcTab);
			history.replaceState(null, '', '#' + t.dataset.lcTab);
		});
	});
	var start = location.hash.slice(1);
	try { start = start || sessionStorage.getItem('lcTab'); } catch (e) {}
	openTab(start || 'servicios');

	/* ---------- Horario semanal ---------- */
	function parse(str) {
		var out = [];
		(str || '').replace(/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/g, function (_, a, b, c, d) {
			out.push([pad(a) + ':' + b, pad(c) + ':' + d]);
		});
		return out;
	}
	function pad(n) { n = String(n); return n.length < 2 ? '0' + n : n; }
	function mins(t) { var p = t.split(':'); return +p[0] * 60 + +p[1]; }
	function addHour(t) {
		var m = Math.min(mins(t) + 60, 23 * 60 + 59);
		return pad(Math.floor(m / 60)) + ':' + pad(m % 60);
	}

	function rangeEl(a, b) {
		var d = document.createElement('div');
		d.className = 'lc-range';
		d.innerHTML = '<input type="time" class="lc-t-a" step="300"><span>a</span><input type="time" class="lc-t-b" step="300">' +
			'<button type="button" class="lc-range-del" aria-label="Quitar bloque">&times;</button>';
		d.querySelector('.lc-t-a').value = a;
		d.querySelector('.lc-t-b').value = b;
		return d;
	}

	function sync(row) {
		var on = $('.lc-day-on', row).checked;
		var parts = [];
		var bad = false;
		$$('.lc-range', row).forEach(function (r) {
			var a = $('.lc-t-a', r).value, b = $('.lc-t-b', r).value;
			var wrong = !a || !b || mins(b) <= mins(a);
			r.classList.toggle('is-bad', wrong);
			if (wrong) { bad = true; return; }
			parts.push(a + '-' + b);
		});
		$('.lc-raw', row).value = on ? parts.join(', ') : '';
		row.classList.toggle('is-off', !on);
		row.classList.toggle('has-bad', bad);
	}

	function draw(row, ranges, on) {
		var box = $('.lc-ranges', row);
		box.innerHTML = '';
		if (!ranges.length) ranges = [['09:00', '13:00']];
		ranges.forEach(function (r) { box.appendChild(rangeEl(r[0], r[1])); });
		$('.lc-day-on', row).checked = on;
		sync(row);
	}

	var dayRows = $$('[data-lc-day]');
	dayRows.forEach(function (row) {
		var r = parse($('.lc-raw', row).value);
		draw(row, r, r.length > 0);

		row.addEventListener('change', function () { sync(row); });
		row.addEventListener('input', function (e) { if (e.target.type === 'time') sync(row); });
		row.addEventListener('click', function (e) {
			if (e.target.closest('.lc-range-add')) {
				var last = $$('.lc-range', row).pop();
				var from = last ? addHour($('.lc-t-b', last).value || '09:00') : '09:00';
				$('.lc-ranges', row).appendChild(rangeEl(from, addHour(from)));
				$('.lc-day-on', row).checked = true;
				sync(row);
			} else if (e.target.closest('.lc-range-del')) {
				var rr = e.target.closest('.lc-range');
				if ($$('.lc-range', row).length > 1) rr.remove();
				else $('.lc-day-on', row).checked = false;
				sync(row);
			} else if (e.target.closest('.lc-copy')) {
				var src = parse($('.lc-raw', row).value);
				if (!src.length) return;
				dayRows.forEach(function (o) {
					if (o !== row && $('.lc-day-on', o).checked) draw(o, src, true);
				});
				flash(e.target.closest('.lc-copy'), 'Copiado ✓');
			}
		});
	});

	function flash(btn, txt) {
		var t = btn.textContent;
		btn.textContent = txt;
		setTimeout(function () { btn.textContent = t; }, 1400);
	}

	/* ---------- Días bloqueados ---------- */
	var raw = $('[data-lc-panel="disponibilidad"] textarea.lc-raw');
	var chips = $('.lc-chips');
	var fmt = new Intl.DateTimeFormat('es', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
	function human(d) { var p = d.split('-'); return fmt.format(new Date(+p[0], p[1] - 1, +p[2])); }
	function blocks() {
		return raw.value.split(/\n+/).map(function (l) { return l.trim(); }).filter(function (l) {
			return /^\d{4}-\d{2}-\d{2}(\.\.\d{4}-\d{2}-\d{2})?$/.test(l);
		});
	}
	function drawChips() {
		var list = blocks().sort();
		chips.innerHTML = '';
		if (!list.length) {
			chips.innerHTML = '<li class="lc-empty">No hay días bloqueados.</li>';
			return;
		}
		list.forEach(function (l) {
			var li = document.createElement('li');
			var p = l.split('..');
			li.textContent = p[1] ? human(p[0]) + ' → ' + human(p[1]) : human(p[0]);
			var x = document.createElement('button');
			x.type = 'button';
			x.innerHTML = '&times;';
			x.setAttribute('aria-label', 'Desbloquear');
			x.addEventListener('click', function () {
				raw.value = blocks().filter(function (o) { return o !== l; }).join('\n');
				drawChips();
			});
			li.appendChild(x);
			chips.appendChild(li);
		});
	}
	$('.lc-b-add').addEventListener('click', function () {
		var a = $('.lc-b-from').value, b = $('.lc-b-to').value;
		if (!a) { $('.lc-b-from').focus(); return; }
		if (b && b < a) { var t = a; a = b; b = t; }
		var line = b && b !== a ? a + '..' + b : a;
		var list = blocks();
		if (list.indexOf(line) < 0) list.push(line);
		raw.value = list.sort().join('\n');
		$('.lc-b-from').value = '';
		$('.lc-b-to').value = '';
		drawChips();
	});
	drawChips();

	/* ---------- Listas editables: servicios y campos ---------- */
	var seq = Date.now();
	function list(box, tpl, addBtn, opts) {
		if (!box || !tpl || !addBtn) return;
		var item = opts.item;
		function refresh() {
			var items = $$(item, box);
			items.forEach(function (it, i) {
				$('.lc-svc-up', it).disabled = i === 0;
				$('.lc-svc-down', it).disabled = i === items.length - 1;
			});
		}
		addBtn.addEventListener('click', function () {
			var wrap = document.createElement('div');
			wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, 'n' + (seq++)).trim();
			var it = wrap.firstElementChild;
			box.appendChild(it);
			refresh();
			$('.lc-svc-name', it).focus();
		});
		box.addEventListener('click', function (e) {
			var it = e.target.closest(item);
			if (!it) return;
			if (e.target.closest('.lc-svc-del')) {
				if (opts.min && $$(item, box).length <= opts.min) { alert(opts.minMsg); return; }
				if (confirm(opts.delMsg)) { it.remove(); refresh(); }
			} else if (e.target.closest('.lc-svc-up') && it.previousElementSibling) {
				box.insertBefore(it, it.previousElementSibling); refresh();
			} else if (e.target.closest('.lc-svc-down') && it.nextElementSibling) {
				box.insertBefore(it.nextElementSibling, it); refresh();
			}
		});
		box.addEventListener('input', function (e) {
			if (e.target.classList.contains('lc-svc-name')) {
				$('.lc-svc-title', e.target.closest(item)).textContent = e.target.value || opts.empty;
			}
		});
		box.addEventListener('change', function (e) {
			if (e.target.classList.contains('lc-type')) {
				var it = e.target.closest(item);
				it.dataset.type = e.target.value;
				$('.lc-type-badge', it).textContent = e.target.options[e.target.selectedIndex].text;
			}
		});
		refresh();
	}

	list($('[data-lc-svcs]'), document.getElementById('lc-svc-tpl'), $('.lc-svc-add'), {
		item: '[data-lc-svc]', min: 1, minMsg: 'Debe quedar al menos un servicio.',
		delMsg: '¿Eliminar este servicio? Las reservas ya hechas no se borran.', empty: 'Nuevo servicio'
	});
	list($('[data-lc-fields]'), document.getElementById('lc-field-tpl'), $('.lc-field-add'), {
		item: '[data-lc-field]', delMsg: '¿Eliminar este campo? Las respuestas ya guardadas no se borran.', empty: 'Nuevo campo'
	});

	/* Aviso si se intenta guardar con bloques mal puestos. */
	$('.lc-form').addEventListener('submit', function (e) {
		var bad = $$('.lc-day-row.has-bad:not(.is-off)');
		if (bad.length) {
			e.preventDefault();
			openTab('disponibilidad');
			bad[0].scrollIntoView({ block: 'center' });
			alert('Revisa los bloques marcados en rojo: la hora de fin debe ser mayor que la de inicio.');
		}
	});
})();
