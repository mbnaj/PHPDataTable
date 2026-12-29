// The browser side of PHPDataTable, https://github.com/mbnaj/PHPDataTable, MIT License. Reads data-config of each .dt box; the page itself answers the calls (?dt=…).
// The state of the list is in the address after #, so a reload or a copied link shows the same rows.
jQuery(function ($) {
	'use strict';

	const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
	let token = null; // [name, value] of the form code of the framework, one for all tables of the page

	/* the editor: Jodit, loaded with the first form that needs it */
	const EDITOR_FILES = ['jodit/jodit.min.css', 'jodit/jodit.min.js', 'dompurify/purify.min.js'];
	let editorFiles;
	const loadFile = url => new Promise((done, fail) => {
		const css = url.endsWith('.css'), x = document.createElement(css ? 'link' : 'script');
		if (css) x.rel = 'stylesheet';
		x.onload = done;
		x.onerror = () => { x.remove(); fail(); };
		x[css ? 'href' : 'src'] = url;
		document.head.append(x);
	});
	const loadEditor = folder => editorFiles ??= Promise.all(EDITOR_FILES.map(f => loadFile(folder + f))).catch(e => { editorFiles = null; throw e; });
	// a saved text may hold anything: scripts are taken out before the editor sees it
	const clean = html => DOMPurify.sanitize(html, {ADD_TAGS: ['iframe'], ADD_ATTR: ['allow', 'allowfullscreen', 'frameborder', 'target']});
	const makeEditor = (area, {language, direction, site, upload}) => {
		let saved = '', base = null, waiting = [];
		const jodit = Jodit.make(area, {
			language: language || 'en', direction, height: 340, toolbarAdaptive: false, zIndex: 0,
			iframe: true, iframeSandbox: 'allow-same-origin', iframeBaseUrl: site, // no script runs in it, and the styles of the page stay outside
			iframeStyle: 'html{margin:0}body{box-sizing:border-box;margin:0;padding:12px;min-height:100%;font:16px/1.8 "Segoe UI",Tahoma,sans-serif;color:#14283F;background:#fff;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{width:100%;border-collapse:collapse}td,th{border:1px solid #B4C5DB;padding:4px 8px;min-width:2em}',
			sourceEditor: 'area', beautifyHTML: false, // the other ones come from another server
			cleanHTML: {sanitizer: clean, removeEventAttributes: true}, disablePlugins: ['speech-recognize', 'ai-assistant', 'about', 'powered-by-jodit', 'file'],
			askBeforePasteHTML: false, askBeforePasteFromWord: false, showXPathInStatusbar: false, hidePoweredByJodit: true,
			buttons: ['undo', 'redo', '|', 'paragraph', 'bold', 'italic', 'underline', 'strikethrough', 'brush', '|', 'align', 'ul', 'ol', '|', 'link', 'image', 'video', 'table', 'hr', '|', 'eraser', 'find', 'source', 'fullsize'],
			uploader: upload ? {
				url: '#', imagesExtensions: ['jpg', 'jpeg', 'png', 'webp', 'gif'],
				customUploadFunction: data => {
					const all = Promise.all([...data.values()].filter(x => x instanceof File).map(upload)).then(urls => ({success: true, time: '', data: {baseurl: '', path: '', files: urls, isImages: urls.map(() => true), messages: []}}));
					waiting.push(all.catch(() => {}));
					return all;
				}
			} : {}
		});
		// the editor tidies a text by itself; until somebody works in it, the text is the saved one
		const touch = () => { base ??= jodit.value; };
		const events = ['pointerdown', 'keydown', 'paste', 'drop', 'beforeinput'];
		events.forEach(e => jodit.container.addEventListener(e, touch, true));
		const ready = Promise.resolve(jodit.waitForReady()).then(() => events.forEach(e => jodit.editor.ownerDocument.addEventListener(e, touch, true)));
		return {
			ready,
			get: () => base === null || jodit.value === base ? saved : jodit.value,
			set: html => { saved = html; base = null; jodit.value = clean(html); jodit.history.clear(); },
			focus: () => jodit.focus(),
			uploaded: async () => { await Promise.all(waiting); waiting = []; },
			destroy: () => jodit.destruct()
		};
	};
	// a window of Bootstrap takes the focus back from the dialogs of the editor
	document.addEventListener('focusin', e => {
		if (e.target.closest?.('.jodit, .jodit-container, .jodit-popup, .jodit-dialog')) e.stopImmediatePropagation();
	});
	$.fn.dataTable.ext.errMode = 'none';

	// Windows over windows: the later one is always in front, and closing it leaves the page behind the earlier one still
	const layers = () => $('.dt-window.modal:visible');
	$(document).on('shown.bs.modal show.bs.modal', '.dt-window', function (e) {
		if (e.target !== this) return;
		const z = 1050 + 20 * layers().not(this).length;
		this.style.zIndex = z;
		setTimeout(() => $('.modal-backdrop').last().css('z-index', z - 10));
	}).on('hidden.bs.modal', '.dt-window', () => { if (layers().length) $('body').addClass('modal-open'); });
	const hex = () => [...crypto.getRandomValues(new Uint8Array(16))].map(x => x.toString(16).padStart(2, '0')).join('');

	const start = function (box) {
		token = $(box).data('config').token || token;
		const $box = $(box), c = $box.data('config'), t = c.texts, find = s => box.querySelector(s), key = `dt:${location.pathname}:${c.id}`, windows = [];
		const note = find('.dt-note'), tools = find('.dt-tools'), chips = find('.dt-chips'), manyBar = find('.dt-many'), panel = find('.dt-filters');
		const ask = document.getElementById(`${c.id}-ask`);
		const picked = new Set();
		let state = {filters: {}, search: ''}, noteTimer, reload = () => {};
		// windows belong to the body: a box with its own scrolling or layer would cut them
		box.querySelectorAll('.dt-window.modal').forEach(w => { w.classList.add('dt', `dt-${c.theme}`); w.dir = box.dir; document.body.append(w); windows.push(w); });

		const modal = (w, action) => c.bootstrap === 5 ? bootstrap.Modal.getOrCreateInstance(w)[action]() : $(w).modal(action);
		const tell = (text, bad = false) => {
			clearTimeout(noteTimer);
			note.textContent = text;
			note.classList.toggle('is-bad', bad);
			note.hidden = false;
			noteTimer = setTimeout(() => note.hidden = true, bad ? 8000 : 2500);
		};
		// Every call; never throws: without a useful answer it is {ok: false, msg}
		const call = async (op, data = {}, post = false, again = false) => {
			const body = new FormData();
			Object.entries({dt: op, t: c.id, ...(c.parent ? {parent: c.parent} : {}), ...(post ? {...(token?.length ? {[token[0]]: token[1]} : {}), [c.csrfField]: c.csrf} : {}), ...data}).forEach(([k, v]) => body.append(k, v instanceof Blob || typeof v === 'string' ? v : JSON.stringify(v)));
			try {
				const r = await fetch(post ? c.address : `${location.pathname}?${new URLSearchParams([...new URLSearchParams(c.address.split('?')[1] || ''), ...body])}`, {method: post ? 'POST' : 'GET', body: post ? body : undefined, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
				const json = await r.json().catch(() => ({}));
				if (json.ok === undefined) { // not from the table: the filter of the framework refused an old code, so nothing has run yet
					if (!post || again || !token?.length || r.status !== 403 || !(await call('token')).ok) return {ok: false, msg: t.no_answer};
					return call(op, data, post, true);
				}
				if (json.csrf) c.csrf = json.csrf;
				if (json.token) token = json.token;
				return json;
			} catch {
				return {ok: false, msg: t.no_answer};
			}
		};

		const link = (mode, id) => { const u = new URL(c.address, location.href); u.searchParams.set('mode', mode); if (id) u.searchParams.set('id', id); if (c.id !== 'dt') u.searchParams.set('t', c.id); return u.pathname + u.search; };
		const menuItems = can => Object.entries(c.actions).filter(([name, a]) => a.menu && can.includes(name));

		const list = () => {
		/* the address */
		const readHash = () => {
			if (c.parent) return {}; // a linked table starts new with every record
			try {
				return JSON.parse(decodeURIComponent(location.hash.slice(1)))[c.id] || {};
			} catch {
				return {};
			}
		};
		const writeHash = q => {
			if (c.parent) return;
			let all = {};
			try { all = JSON.parse(decodeURIComponent(location.hash.slice(1))) || {}; } catch { /* empty or not ours */ }
			const own = {...(q.page > 1 && {page: q.page}), ...(q.size !== c.size && {size: q.size}), ...(q.sort && (q.sort !== c.order[0] || q.dir !== c.order[1]) && {sort: q.sort, dir: q.dir}), ...(q.search && {search: q.search}), ...(Object.keys(q.filters).length && {filters: q.filters})};
			if (Object.keys(own).length) all[c.id] = own; else delete all[c.id];
			history.replaceState(null, '', location.pathname + location.search + (Object.keys(all).length ? '#' + encodeURIComponent(JSON.stringify(all)) : ''));
		};
		const start = readHash();
		state.search = typeof start.search === 'string' ? start.search : '';
		c.filters.forEach(f => { const v = start.filters?.[f.name]; if (v && typeof v.value === 'string' && typeof v.op === 'string') state.filters[f.name] = v; });

		/* cells */
		const word = (options, value) => (options.find(o => o[0] === String(value)) || [])[1];
		const cell = (col, value, row) => {
			const can = row._can.includes('edit');
			if (col.type === 'switch' && col.edit) {
				return `<label class="dt-switch"><input type="checkbox" role="switch" data-set="${col.name}" aria-label="${esc(col.title)}"${+value ? ' checked' : ''}${can ? '' : ' disabled'}><span></span></label>`;
			}
			if (col.edit && can) {
				return `<input type="${col.type === 'number' ? 'number' : 'text'}" class="form-control dt-inline" data-set="${col.name}" data-was="${esc(value)}" value="${esc(value)}" aria-label="${esc(col.title)}">`;
			}
			if (col.type === 'switch') return `<span class="dt-pill ${+value ? 'is-on' : ''}">${esc(word(col.options, value) ?? value)}</span>`;
			if (col.type === 'image') return value ? `<img class="dt-thumb" src="${esc(value)}" alt="" loading="lazy">` : '<span class="dt-none">-</span>';
			if (col.html) return value ?? '';
			const text = word(col.options, value) ?? value;
			return text === null || text === '' ? '<span class="dt-none">-</span>' : `<span dir="auto">${esc(text)}</span>`;
		};
		const open = (name, icon, title, id) => `<a class="dt-icon" data-do="${name}" href="${esc(link(name === 'copy' ? 'add' : name, id))}" title="${esc(title)}" aria-label="${esc(title)}"><i class="fa fa-${icon}" aria-hidden="true"></i></a>`;
		const button = (name, icon, title, kind = '') => `<button type="button" class="dt-icon ${kind}" data-do="${name}" title="${esc(title)}" aria-label="${esc(title)}"><i class="fa fa-${esc(icon)}" aria-hidden="true"></i></button>`;
		const buttons = row => c.buttons.map(name => {
			const a = c.actions[name];
			if (name === 'copy') return open('copy', 'copy', t.copy, row._id);
			if (!row._can.includes(name) || a?.menu) return '';
			if (name === 'view') return open('view', 'eye', t.view, row._id);
			if (name === 'edit') return open('edit', 'pencil', t.edit, row._id);
			if (name === 'delete') return button('delete', 'trash-o', t.delete, 'is-danger');
			return a.url ? `<a class="dt-icon" href="${esc(a.url.replace('{id}', encodeURIComponent(row._id)))}" target="_blank" rel="noopener" title="${esc(a.title)}" aria-label="${esc(a.title)}"><i class="fa fa-${esc(a.icon)}" aria-hidden="true"></i></a>` : button(name, a.icon, a.title, a.danger ? 'is-danger' : '');
		}).join('') + (menuItems(row._can).length ? `<button type="button" class="dt-icon" data-more title="${esc(t.more)}" aria-label="${esc(t.more)}" aria-haspopup="menu"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button>` : '');

		const label = (td, text) => td.setAttribute('data-label', text);
		const columns = c.columns.map(col => ({data: col.name, name: col.name, orderable: col.sort, visible: !col.hidden, className: `dt-col-${col.type}${col.align ? ` dt-at-${col.align}` : ''}`, render: (v, type, row) => type === 'display' ? cell(col, v, row) : v, createdCell: td => label(td, col.title)}));
		if (c.many) columns.unshift({data: '_id', orderable: false, className: 'dt-pick', render: (id, type) => type === 'display' ? `<input type="checkbox" data-pick aria-label="${esc(t.select_row)}">` : id});
		if (c.buttons.length) columns.push({data: null, orderable: false, className: 'dt-actions', render: (d, type, row) => type === 'display' ? buttons(row) : ''});
		const shift = c.many ? 1 : 0, index = name => c.columns.findIndex(x => x.name === name) + shift;
		const saved = (() => { try { return JSON.parse(localStorage.getItem(key)) || {}; } catch { return {}; } })();
		c.columns.forEach(col => { if (col.name in saved) columns[index(col.name)].visible = saved[col.name]; });

		const query = d => ({page: Math.floor(d.start / d.length) + 1, size: d.length, sort: d.order[0] ? columns[d.order[0].column].name : '', dir: d.order[0]?.dir || 'asc', search: state.search, filters: state.filters});
		const size = c.sizes.includes(start.size) ? start.size : c.size;
		const sorted = c.columns.some(x => x.name === start.sort && x.sort) ? [start.sort, start.dir === 'desc' ? 'desc' : 'asc'] : c.order;
		let last = {};
		const grid = $box.find('.dt-table').on('xhr.dt', () => $box.removeClass('is-loading')).DataTable({
			serverSide: true, autoWidth: false, searching: false, pageLength: size, lengthMenu: c.sizes, displayStart: ((Number.isInteger(start.page) && start.page > 0 ? start.page : 1) - 1) * size,
			order: sorted.length && index(sorted[0]) >= shift ? [[index(sorted[0]), sorted[1]]] : [], orderMulti: false,
			dom: "<'dt-scroll't><'dt-foot'lip>", columns, rowId: row => `${c.id}-row-${row._id}`,
			language: {info: t.info, infoEmpty: '', infoFiltered: t.info_filtered, lengthMenu: t.per_page, emptyTable: t.empty, zeroRecords: t.not_found, loadingRecords: t.loading, paginate: {previous: t.prev, next: t.next}},
			ajax: async (d, done) => {
				$box.addClass('is-loading');
				const r = await call('rows', {q: last = query(d)});
				if (!r.ok) tell(r.msg, true);
				done({draw: d.draw, recordsTotal: r.total || 0, recordsFiltered: r.found || 0, data: r.rows || []});
				if (r.ok) writeHash(last);
				const sums = find('.dt-sums');
				sums.hidden = !r.sums?.length;
				sums.innerHTML = (r.sums || []).map(([title, value]) => `<span>${esc(t.sum)} ${esc(title)}: <b dir="ltr">${esc(value)}</b></span>`).join('');
				if (r.ok && !r.rows.length && r.found && last.page > 1) grid.page('last').draw('page'); // the last rows were deleted
			},
			drawCallback: () => { picked.clear(); count(); }
		});
		reload = () => grid.draw('page');

		/* search, filters, columns, export */
		const search = find('[data-dt=search]');
		if (search) {
			let timer;
			search.value = state.search;
			search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { state.search = search.value.trim(); grid.draw(); }, 300); });
		}
		const showFilters = () => {
			if (!panel) return;
			c.filters.forEach(f => {
				const w = panel.querySelector(`[data-filter=${f.name}]`), on = state.filters[f.name], op = w.querySelector('.dt-op');
				if (f.type === 'period') w.querySelectorAll('input').forEach((x, i) => { x.value = (on?.value ?? '|').split('|')[i] || ''; }); else (w.querySelector('input') || w.querySelector('select')).value = on?.value ?? '';
				if (op) op.value = on?.op ?? op.options[0].value;
			});
			const names = Object.keys(state.filters);
			chips.hidden = !names.length;
			chips.innerHTML = names.map(name => {
				const f = c.filters.find(x => x.name === name), v = state.filters[name];
				const [from, until] = v.value.split('|');
				const text = f.type === 'period' ? [f.title, from && `${t.from} ${from}`, until && `${t.until} ${until}`].filter(Boolean).join(' ') : `${f.title} ${f.type === 'select' ? ':' : t[v.op]} ${word(f.options, v.value) ?? v.value}`;
				return `<button type="button" data-chip="${name}" aria-label="${esc(t.clear)}: ${esc(text)}">${esc(text)} <i class="fa fa-times" aria-hidden="true"></i></button>`;
			}).join('');
			tools.querySelector('[data-dt=filters]').classList.toggle('is-on', names.length > 0);
		};
		if (panel) {
			const toggle = tools.querySelector('[data-dt=filters]');
			toggle.addEventListener('click', () => { panel.hidden = !panel.hidden; toggle.setAttribute('aria-expanded', !panel.hidden); });
			panel.addEventListener('submit', e => {
				e.preventDefault();
				state.filters = {};
				c.filters.forEach(f => {
					const w = panel.querySelector(`[data-filter=${f.name}]`), period = f.type === 'period';
					const value = period ? [...w.querySelectorAll('input')].map(x => x.value).join('|') : (w.querySelector('input') || w.querySelector('select')).value.trim();
					if (value !== '' && value !== '|') state.filters[f.name] = {op: period ? 'between' : w.querySelector('.dt-op')?.value || 'is', value};
				});
				showFilters();
				grid.draw();
			});
			panel.querySelector('[data-dt=clear]').addEventListener('click', () => { state.filters = {}; showFilters(); grid.draw(); });
			chips.addEventListener('click', e => { const b = e.target.closest('[data-chip]'); if (b) { delete state.filters[b.dataset.chip]; showFilters(); grid.draw(); } });
			showFilters();
		}
		$box.find('[data-column]').each(function () { this.checked = grid.column(index(this.dataset.column)).visible(); }).on('change', function () {
			grid.column(index(this.dataset.column)).visible(this.checked);
			try { localStorage.setItem(key, JSON.stringify({...JSON.parse(localStorage.getItem(key) || '{}'), [this.dataset.column]: this.checked})); } catch { /* no storage: only for now */ }
		});
		$box.find('[data-dt=columns]').on('click', e => e.stopPropagation());
		/* a menu opens to the other side when it would leave its window or the page (Bootstrap 5 does this by itself) */
		if (c.bootstrap === 3) $(tools).find('.dropdown').on('shown.bs.dropdown', function () {
			const menu = this.querySelector('.dropdown-menu'), room = (this.closest('.modal-content') || document.documentElement).getBoundingClientRect();
			menu.classList.remove('dt-other-side');
			const at = menu.getBoundingClientRect();
			menu.classList.toggle('dt-other-side', at.left < room.left || at.right > room.right);
		});
		$box.find('[data-export]').on('click', function () { location.href = `${location.pathname}?${new URLSearchParams({...Object.fromEntries(new URLSearchParams(c.address.split('?')[1] || '')), dt: 'export', t: c.id, parent: c.parent, type: this.dataset.export, q: JSON.stringify(last)})}`; });
		$box.find('[data-dt=print]').on('click', () => window.print());

		/* rows */
		const rowOf = el => grid.row(el.closest('tr'));
		const count = () => {
			if (!c.many) return;
			manyBar.hidden = !picked.size;
			find('[data-dt=count]').textContent = picked.size;
			const all = find('[data-dt=all]'), rows = grid ? grid.rows().count() : 0;
			all.checked = rows > 0 && picked.size === rows;
			all.indeterminate = picked.size > 0 && !all.checked;
		};
		const pick = (input, on) => { const id = String(rowOf(input).data()._id); input.checked = on; input.closest('tr').classList.toggle('is-picked', on); picked[on ? 'add' : 'delete'](id); };
		$box.on('change', '[data-pick]', function () { pick(this, this.checked); count(); });
		$box.on('change', '[data-dt=all]', function () { $box.find('[data-pick]').each((i, x) => pick(x, this.checked)); count(); });
		$box.on('click', '[data-dt=unselect]', () => { $box.find('[data-pick]').each((i, x) => pick(x, false)); count(); });
		$box.on('change', '[data-set]', async function () {
			const box = this.type === 'checkbox', row = rowOf(this).data();
			this.disabled = true;
			const r = await call('set', {id: String(row._id), name: this.dataset.set, value: box ? String(+this.checked) : this.value}, true);
			this.disabled = false;
			tell(r.msg, !r.ok);
			if (r.ok) {
				this.dataset.was = this.value;
				if (this.dataset.set === last.sort) reload();
			} else if (box) {
				this.checked = !this.checked;
			} else {
				this.value = this.dataset.was;
			}
		});

		$box.on('click', '[data-many]', function () { act(this.dataset.many, [...picked]); });
		$box.on('click', '[data-more]', function (e) { e.stopPropagation(); const row = rowOf(this).data(); more(this, String(row._id), row._can); });
		$box.on('click', 'a[data-do], button[data-do]', function (e) {
			const id = String(rowOf(this).data()._id), name = this.dataset.do, mode = name === 'copy' ? 'add' : name;
			if (this.tagName === 'A') {
				if (e.ctrlKey || e.metaKey || e.shiftKey || c.modes[mode].open === 'page') return remember();
				e.preventDefault();
				return forms[mode].open(id, name === 'copy');
			}
			act(name, [id]);
		});
		$box.on('click', '[data-dt=add]', function (e) {
			if (e.ctrlKey || e.metaKey || e.shiftKey || c.modes.add.open === 'page') return remember();
			e.preventDefault();
			forms.add.open(null);
		});
		};
		// the page of a record leads back to the same rows
		const remember = () => { try { sessionStorage.setItem(key, location.hash); } catch { /* the first rows then */ } };
		const backTo = () => { let hash = ''; try { hash = sessionStorage.getItem(key) || ''; } catch { /* no storage */ } return c.address + hash; };

		/* questions */
		const question = (text, yes, run, danger = false, gone = false) => {
			ask.querySelector('.dt-question').textContent = text;
			ask.querySelector('.dt-ask-note').hidden = !gone;
			const b = ask.querySelector('[data-dt=yes]'), error = ask.querySelector('.dt-error-top');
			b.textContent = yes;
			b.className = danger ? 'btn btn-danger' : 'btn btn-primary';
			error.hidden = true;
			b.onclick = async () => {
				b.disabled = true;
				const r = await run();
				b.disabled = false;
				if (!r.ok) { error.textContent = r.msg; error.hidden = false; return; }
				modal(ask, 'hide');
				tell(r.msg);
				changed();
			};
			modal(ask, 'show');
		};
		const act = async (name, ids) => {
			if (name === 'delete') {
				return question(ids.length > 1 ? `${t.delete_many} (${ids.length})` : t.delete_one, t.delete, () => call('delete', {ids}, true), true, true);
			}
			const a = c.actions[name], once = hex(), run = () => call('act', {name, ids, key: once}, true);
			if (a.url) return window.open(a.url.replace('{id}', encodeURIComponent(ids[0])), '_blank', 'noopener');
			if (a.form) return forms[`act-${name}`].open(ids);
			if (a.ask) return question(a.ask, a.title, run, a.danger);
			const r = await run();
			tell(r.msg, !r.ok);
			if (r.ok) changed();
		};

		// after any change: the list, and the record that is open behind the window
		const changed = () => {
			reload();
			Object.values(forms).forEach(f => f.refresh());
		};

		/* the "more" menu */
		let menu, opener;
		const closeMenu = (focus = false) => { menu?.remove(); menu = null; opener?.setAttribute('aria-expanded', 'false'); if (focus) opener?.focus(); };
		const more = (from, id, can) => {
			const again = menu && opener === from;
			closeMenu();
			if (again) return;
			opener = from;
			menu = document.createElement('div');
			menu.className = `dt dt-${c.theme} dt-menu`;
			menu.dir = box.dir;
			menu.setAttribute('role', 'menu');
			menu.innerHTML = menuItems(can).map(([name, a]) => a.url ? `<a role="menuitem" href="${esc(a.url.replace('{id}', encodeURIComponent(id)))}" target="_blank" rel="noopener"><i class="fa fa-${esc(a.icon)}" aria-hidden="true"></i> ${esc(a.title)}</a>`
				: `<button type="button" role="menuitem" data-name="${name}"${a.danger ? ' class="is-danger"' : ''}><i class="fa fa-${esc(a.icon)}" aria-hidden="true"></i> ${esc(a.title)}</button>`).join('');
			(from.closest('.modal') || document.body).append(menu); // a window keeps the focus inside
			const r = from.getBoundingClientRect(), w = menu.offsetWidth, h = menu.offsetHeight;
			const place = {left: Math.max(8, Math.min(innerWidth - w - 8, box.dir === 'rtl' ? r.left : r.right - w)), top: r.bottom + h + 8 > innerHeight ? Math.max(8, r.top - h - 4) : r.bottom + 4};
			// inside a window "fixed" counts from the window when it is moved by an effect
			Object.assign(menu.style, {left: `${place.left}px`, top: `${place.top}px`});
			from.setAttribute('aria-expanded', 'true');
			menu.addEventListener('click', e => { const b = e.target.closest('[data-name]'); closeMenu(); if (b) act(b.dataset.name, [id]); });
			menu.addEventListener('keydown', e => {
				const items = [...menu.children], i = items.indexOf(document.activeElement);
				if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); items[(i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus(); }
				if (e.key === 'Escape') { e.stopPropagation(); closeMenu(true); }
			});
			menu.children[0].focus({preventScroll: true});
		};
		$(document).on('click', e => { if (menu && !menu.contains(e.target) && !opener.contains(e.target)) closeMenu(); });
		window.addEventListener('scroll', e => { if (menu && !menu.contains(e.target)) closeMenu(); }, true);

		/* one record: the forms of the modes view, add and edit, and of the actions (act-…) */
		const forms = {};
		const makeForm = mode => {
			const el = document.getElementById(`${c.id}-form-${mode}`);
			if (!el) return null;
			const form = el.querySelector('.dt-form'), {fields} = c.modes[mode], isPage = el.classList.contains('dt-page'), isAction = mode.startsWith('act-');
			const inputs = fields.filter(f => f.type !== 'label' && mode !== 'view');
			let current = null, first = null, busy = false, sure = false, once = '', can = [], chosen = {};
			const made = {}; // the editors of this form
			const input = name => form.querySelector(`[name="${name}"]`), editor = f => made[f.name];
			const boxes = name => [...form.querySelectorAll(`[name="${name}"]`)];
			const values = () => Object.fromEntries(inputs.map(f => [f.name, f.type === 'choices' ? boxes(f.name).filter(x => x.checked).map(x => x.value).join(',') : f.type === 'switch' ? String(+input(f.name).checked) : f.type === 'lookup' ? chosen[f.name] ?? '' : editor(f) ? editor(f).get() : input(f.name).value]));
			const dirty = () => mode !== 'view' && first !== null && JSON.stringify(values()) !== first;
			const top = form.querySelector('.dt-error-top');

			/* tabs and linked tables */
			const tabs = [...el.querySelectorAll('[role=tab]')];
			const showChild = async (pane, name) => {
				pane.querySelectorAll('[data-show]').forEach(b => b.setAttribute('aria-pressed', b.dataset.show === name));
				for (const w of pane.querySelectorAll('[data-child]')) {
					w.hidden = w.dataset.child !== name;
					if (w.hidden || w.dataset.of === current) continue;
					clearChild(w);
					w.dataset.of = current;
					w.innerHTML = `<p class="dt-wait">${esc(t.loading)}</p>`;
					const r = await call('child', {name, id: current});
					if (w.dataset.of !== current) return; // another record meanwhile
					if (!r.ok) { w.dataset.of = ''; w.textContent = r.msg; continue; }
					w.innerHTML = r.html;
					w.end = start(w.querySelector('.dt'));
				}
			};
			const clearChild = w => { w.end?.(); w.end = null; w.dataset.of = ''; w.innerHTML = ''; };
			const showPane = pane => { const w = pane.querySelector('[data-show][aria-pressed=true]')?.dataset.show || pane.querySelector('[data-child]')?.dataset.child; if (w && current !== null) showChild(pane, w); };
			const showTab = (i, focus = false) => {
				tabs.forEach(b => { const on = b.dataset.tab === i; b.setAttribute('aria-selected', on); b.tabIndex = on ? 0 : -1; if (on && focus) b.focus(); });
				el.querySelectorAll('[data-pane]').forEach(p => { p.hidden = tabs.length > 0 && p.dataset.pane !== i; if (!p.hidden) showPane(p); });
			};
			tabs.forEach((b, n) => {
				b.addEventListener('click', () => showTab(b.dataset.tab));
				b.addEventListener('keydown', e => {
					const step = {ArrowRight: box.dir === 'rtl' ? -1 : 1, ArrowLeft: box.dir === 'rtl' ? 1 : -1}[e.key];
					if (step) showTab(tabs[(n + step + tabs.length) % tabs.length].dataset.tab, true);
				});
			});
			el.addEventListener('click', e => {
				const pill = e.target.closest('[data-show]'), a = e.target.closest('[data-act]');
				if (pill) showChild(pill.closest('[data-pane]'), pill.dataset.show);
				if (a && !a.closest('.dt-child')) act(a.dataset.act, [current]);
			});

			const errors = (words, text = '') => {
				form.querySelectorAll('.dt-field').forEach(w => {
					const x = words[w.dataset.field], e = w.querySelector('.dt-error');
					if (!e) return;
					w.classList.toggle('is-wrong', !!x);
					e.textContent = x || '';
					e.hidden = !x;
					input(w.dataset.field).setAttribute('aria-invalid', !!x);
				});
				tabs.forEach(b => {
					const n = form.querySelectorAll(`[data-pane="${b.dataset.tab}"] .is-wrong`).length, sign = b.querySelector('.dt-tab-errors');
					sign.hidden = !n;
					sign.textContent = n || '';
					sign.title = n ? `${n} ${t.tab_errors}` : '';
				});
				top.textContent = text;
				top.hidden = !text;
				const bad = form.querySelector('.dt-field.is-wrong');
				if (bad) {
					const pane = bad.closest('[data-pane]'), f = fields.find(x => x.name === bad.dataset.field);
					if (tabs.length && pane.hidden) showTab(pane.dataset.pane);
					bad.scrollIntoView({block: 'nearest'});
					(editor(f) || input(f.name)).focus();
				} else if (text) top.scrollIntoView({block: 'nearest'});
			};

			/* a field that searches another table */
			const setLookup = (name, id, text) => { chosen[name] = id; input(name).value = text; input(name).dataset.text = text; };
			inputs.filter(f => f.type === 'lookup').forEach(f => {
				const field = input(f.name), list = field.nextElementSibling;
				let timer, asked = 0;
				const close = () => { list.hidden = true; field.setAttribute('aria-expanded', 'false'); field.removeAttribute('aria-activedescendant'); };
				const choose = li => { setLookup(f.name, li.dataset.id, li.dataset.text); close(); };
				field.addEventListener('input', () => {
					clearTimeout(timer);
					if (field.value.trim() === '') { setLookup(f.name, '', ''); return close(); }
					timer = setTimeout(async () => {
						const n = ++asked, r = await call('lookup', {mode, name: f.name, term: field.value});
						if (n !== asked || document.activeElement !== field) return;
						list.innerHTML = r.ok && r.items.length ? r.items.map(([id, text], i) => `<li role="option" id="${field.id}-${i}" data-id="${esc(id)}" data-text="${esc(text)}">${esc(text)}</li>`).join('') : `<li class="dt-none">${esc(r.ok ? t.not_found : r.msg)}</li>`;
						list.hidden = false;
						field.setAttribute('aria-expanded', 'true');
					}, 250);
				});
				field.addEventListener('keydown', e => {
					const items = [...list.querySelectorAll('[role=option]')], i = items.findIndex(x => x.classList.contains('is-on'));
					if (list.hidden) return;
					if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); field.value = field.dataset.text; return close(); }
					if (e.key === 'Enter') { e.preventDefault(); if (items[Math.max(i, 0)]) choose(items[Math.max(i, 0)]); return; }
					if ((e.key !== 'ArrowDown' && e.key !== 'ArrowUp') || !items.length) return;
					e.preventDefault();
					items[i]?.classList.remove('is-on');
					const next = items[(i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length];
					next.classList.add('is-on');
					next.scrollIntoView({block: 'nearest'});
					field.setAttribute('aria-activedescendant', next.id);
				});
				list.addEventListener('mousedown', e => { const li = e.target.closest('[role=option]'); e.preventDefault(); if (li) choose(li); });
				field.addEventListener('blur', () => { clearTimeout(timer); asked++; field.value = field.dataset.text ?? ''; close(); }); // only a chosen row counts
			});

			/* a picture of its own field: it is sent at once, and the row gets its name when it is saved */
			const setImage = (name, file, url) => {
				const w = input(name).parentElement, img = w.querySelector('img');
				input(name).value = file;
				img.hidden = w.querySelector('[data-image-off]').hidden = !file;
				if (file) img.src = url; else img.removeAttribute('src');
			};
			form.querySelectorAll('[data-image]').forEach(x => x.addEventListener('change', async () => {
				if (!x.files[0]) return;
				const name = x.dataset.image, b = el.querySelector('[type=submit]');
				x.disabled = b.disabled = true;
				const r = await call('picture', {mode, name, file: x.files[0]}, true);
				x.disabled = b.disabled = false;
				x.value = '';
				errors(r.ok ? {} : {[name]: r.msg});
				if (r.ok) setImage(name, r.name, r.url);
			}));
			form.addEventListener('click', e => { const b = e.target.closest('[data-image-off]'); if (b) setImage(b.dataset.imageOff, '', ''); });

			const picture = async file => {
				const r = await call('picture', {file}, true);
				if (r.ok) return r.url;
				tell(r.msg, true);
				throw new Error(r.msg);
			};
			const editors = async () => {
				const list = inputs.filter(f => f.type === 'editor' && !editor(f));
				if (!list.length) return;
				try { await loadEditor(c.assets); } catch { return; } // without it the field is a plain text
				list.forEach(f => made[f.name] ??= makeEditor(input(f.name), {language: c.texts.editor, direction: box.dir, site: new URL(c.site, location.href).href, upload: c.pictures ? picture : null}));
				await Promise.all(list.map(f => made[f.name].ready));
			};
			const leave = on => { const x = el.querySelector('.dt-unsaved'); if (x) { x.hidden = !on; el.querySelector('.dt-end').hidden = on; } };
			const showTexts = texts => fields.forEach(f => {
				const w = form.querySelector(`[data-text="${f.name}"]`), text = texts[f.name] ?? '';
				if (!w) return;
				if (f.type === 'image') { w.innerHTML = text ? `<img class="dt-picture" src="${esc(text)}" alt="">` : '-'; return; }
				if (f.html && f.type !== 'editor') { w.innerHTML = text; return; }
				if (f.type === 'editor' && text) { // the text of a page may hold anything: it is shown without scripts
					const frame = document.createElement('iframe');
					frame.setAttribute('sandbox', '');
					frame.srcdoc = `<body dir="${box.dir}" style="font:16px/1.8 Segoe UI,Tahoma,sans-serif;color:#14283F">${text}`;
					w.replaceChildren(frame);
					return;
				}
				w.textContent = text === '' ? '-' : text;
			});
			// id null: a new row; copy: a new row with the values of another; for an action the ids of its rows
			const open = async (id, copy = false) => {
				if (isAction) current = id; else current = copy ? null : id;
				first = null;
				once = hex();
				errors({});
				leave(false);
				sure = false;
				el.querySelectorAll('.dt-child').forEach(clearChild);
				if (!isAction) el.querySelector('.modal-title').textContent = copy ? t.copy_title : id === null ? t.new_title : `${t[`${mode}_title`]} #${id}`;
				if (tabs.length) showTab(tabs[0].dataset.tab);
				el.classList.add('is-loading');
				if (!isPage) modal(el, 'show');
				const [r] = await Promise.all([id === null || isAction ? {ok: true, values: {}, texts: {}, can: []} : call('row', {mode, id}), editors()]);
				el.classList.remove('is-loading');
				if (!r.ok) {
					sure = true;
					tell(r.msg, true);
					if (!isPage) modal(el, 'hide');
					return reload();
				}
				can = r.can;
				buttons();
				inputs.forEach(f => {
					let v = f.name in r.values ? r.values[f.name] ?? '' : f.default;
					const x = input(f.name);
					if (copy && f.unique) v = '';
					if (f.type === 'lookup') return setLookup(f.name, String(v), r.texts[f.name] ?? '');
					if (f.type === 'image') return setImage(f.name, String(v), v ? r.texts[f.name] ?? '' : '');
					if (f.type === 'choices') return boxes(f.name).forEach(b => { b.checked = String(v).split(',').includes(b.value); });
					if (f.type === 'datetime') v = String(v).slice(0, 16).replace(' ', 'T');
					if (f.type === 'date') v = String(v).slice(0, 10);
					if (x.tagName === 'SELECT' && v !== '' && ![...x.options].some(o => o.value === String(v))) x.add(new Option(v, v)); // an old value that is no choice any more
					if (f.type === 'switch') x.checked = !!+v; else x.value = v;
					editor(f)?.set(String(v));
				});
				showTexts(r.texts);
				first = JSON.stringify(values());
				if (!tabs.length) el.querySelectorAll('[data-pane]').forEach(showPane);
				if (inputs[0] && !isPage) (editor(inputs[0]) || input(inputs[0].name)).focus();
			};
			const buttons = () => {
				el.querySelectorAll('[data-act]').forEach(b => { if (!b.closest('.dt-child')) b.hidden = !can.includes(b.dataset.act); });
				const m = el.querySelector('[data-dt=more]'), e = el.querySelector('[data-dt=to-edit]');
				if (m) m.hidden = !menuItems(can).length;
				if (e) e.hidden = !can.includes('edit');
			};
			// something else changed this record: new texts and tables, but nothing that was typed is lost
			const refresh = async () => {
				if (isAction || current === null || (!isPage && !$(el).is(':visible'))) return;
				const was = dirty(), r = await call('row', {mode, id: current});
				if (r.msg === t.gone) { sure = true; if (isPage) location.href = backTo(); else modal(el, 'hide'); }
				if (!r.ok) return;
				can = r.can;
				buttons();
				showTexts(r.texts);
				if (!was) { inputs.forEach(f => { if (!['editor', 'lookup', 'password', 'switch', 'choices', 'image'].includes(f.type) && f.name in r.values) input(f.name).value = f.type === 'date' ? String(r.values[f.name] ?? '').slice(0, 10) : f.type === 'datetime' ? String(r.values[f.name] ?? '').slice(0, 16).replace(' ', 'T') : r.values[f.name] ?? ''; }); first = JSON.stringify(values()); }
				el.querySelectorAll('.dt-child').forEach(clearChild);
				el.querySelectorAll('[data-pane]').forEach(p => { if (!p.hidden) showPane(p); });
			};

			form.addEventListener('submit', async e => {
				e.preventDefault();
				if (busy || first === null || mode === 'view') return;
				busy = true;
				const b = el.querySelector('[type=submit]');
				b.disabled = true;
				await Promise.all(inputs.map(f => editor(f)?.uploaded()));
				const r = isAction ? await call('act', {name: mode.slice(4), ids: current, values: values(), key: once}, true) : await call('save', {id: current ?? '', values: values()}, true);
				b.disabled = busy = false;
				if (!r.ok) return errors(r.errors || {}, r.msg);
				sure = true;
				tell(r.msg);
				if (!isPage) { modal(el, 'hide'); return changed(); }
				if (mode === 'add') { location.href = c.modes.edit && c.buttons.includes('edit') ? link('edit', r.id) : backTo(); return; }
				errors({});
				first = JSON.stringify(values());
				sure = false;
				changed();
			});
			if (isPage) {
				box.querySelectorAll('[data-dt=back]').forEach(a => { a.href = backTo(); });
			} else {
				$(el).on('hide.bs.modal', e => {
					if (e.target !== el || sure || !dirty()) return;
					e.preventDefault();
					leave(true);
					el.querySelector('[data-dt=stay]')?.focus();
				}).on('hidden.bs.modal', e => { if (e.target === el) { closeMenu(); el.querySelectorAll('.dt-child').forEach(clearChild); } });
				if (isAction) sure = true;
			}
			el.querySelector('[data-dt=stay]')?.addEventListener('click', () => leave(false));
			el.querySelector('[data-dt=discard]')?.addEventListener('click', () => { sure = true; modal(el, 'hide'); });
			el.querySelector('[data-dt=more]')?.addEventListener('click', function (e) { e.stopPropagation(); more(this, current, can); });
			el.querySelector('[data-dt=to-edit]')?.addEventListener('click', () => {
				if (isPage || c.modes.edit.open === 'page') { location.href = link('edit', current); return; }
				const id = current;
				$(el).one('hidden.bs.modal', () => forms.edit.open(id));
				modal(el, 'hide');
			});
			window.addEventListener('beforeunload', e => { if (!isAction && !sure && (isPage || $(el).is(':visible')) && dirty()) e.preventDefault(); });
			return {open, refresh, end: () => Object.values(made).forEach(e => e.destroy())};
		};
		Object.keys(c.modes).forEach(mode => { const f = makeForm(mode); if (f) forms[mode] = f; });
		if (c.modes.add.fields.concat(c.modes.edit.fields).some(f => f.type === 'editor') && (forms.add || forms.edit)) { // ready before the first form is opened
			setTimeout(() => {
				EDITOR_FILES.forEach(f => $('<link rel="prefetch">').attr('href', c.assets + f).appendTo('head'));
			}, 500);
		}
		if (c.page) forms[c.page.mode].open(c.page.mode === 'add' ? null : c.page.id); else list();
		return () => { closeMenu(); Object.values(forms).forEach(f => f.end()); windows.forEach(w => { if (w.classList.contains('in') || w.classList.contains('show')) modal(w, 'hide'); w.remove(); }); };
	};
	$('.dt[data-config]').each(function () { start(this); });
});
