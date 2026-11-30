/* Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    dolifarm/js/dolifarm_newlink.js
 * \ingroup dolifarm
 * \brief   "+" next to a linked field of the cards of the suite (Dolibarr button "butActionNew"): the page to go back
 *          to after the creation keeps the values already typed in the form, and the new record goes into the field
 *          of the "+" (Dolibarr only adds "fk_<class>=id" and loses the form, see the TODO in showInputField()).
 *          The forms of Dolibarr read their values from the URL (GETPOST), so the values are added to "backtopage".
 */
(function () {
	var MARK = '--IDFORBACKTOPAGE--';
	var SKIP = { token: 1, action: 1, id: 1, backtopage: 1, backtopageforcancel: 1, backtopagejsfields: 1, cancel: 1, save: 1 };

	function dolifarmNewLink(ev) {
		var link = ev.target.closest ? ev.target.closest('a.butActionNew') : null;
		if (!link || !/\/custom\/(dolifarm|dolitrace|dolifield)\//.test(window.location.pathname)) {
			return;
		}
		var form = link.closest('form');
		var url = new URL(link.href, window.location.href);
		var back = url.searchParams.get('backtopage');
		if (!form || !back || back.indexOf(MARK) < 0) {
			return;
		}
		// Field of the "+": the list in the same cell
		var cell = link.closest('td') || link.parentNode;
		var field = cell ? cell.querySelector('select[name], input[name]:not([type=hidden])') : null;
		var target = field ? field.name : '';

		var backurl = new URL(back, window.location.origin);
		var keep = [];
		backurl.searchParams.forEach(function (value, name) {
			if (value !== MARK) {
				keep.push([name, value]);
			}
		});
		var params = new URLSearchParams();
		keep.forEach(function (p) {
			params.append(p[0], p[1]);
		});
		new FormData(form).forEach(function (value, name) {
			if (typeof value !== 'string' || value === '' || value.length > 500 || SKIP[name] || name === target || params.has(name)) {
				return;
			}
			params.append(name, value);
		});
		if (target) {
			params.set(target, MARK);
		}
		backurl.search = params.toString().replace(encodeURIComponent(MARK), MARK);
		url.searchParams.set('backtopage', backurl.pathname + backurl.search);

		// The new record belongs to the farm of the form (plot, operator...)
		var soc = form.querySelector('[name=fk_soc]');
		if (soc && parseInt(soc.value, 10) > 0 && target !== 'fk_soc' && !url.searchParams.has('fk_soc') && url.pathname.indexOf('/custom/') >= 0) {
			url.searchParams.set('fk_soc', soc.value);
		}
		link.href = url.toString();
	}

	document.addEventListener('click', dolifarmNewLink, true);
})();
