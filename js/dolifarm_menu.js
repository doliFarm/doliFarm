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
 * \file    dolifarm/js/dolifarm_menu.js
 * \ingroup dolifarm
 * \brief   Order of the top menu: Home, the menu of the suite (doliFarm, with the sections of doliTrace and doliField),
 *          then the work of the farm: Manufacturing ("Lavorazioni"), Products ("Logistica"), Third parties ("Contatti")
 *          (2026-12-16), then the other menus in the order of Dolibarr.
 *          The menu manager of Dolibarr prints its own top menus first and the list is a CSS table (no "order"):
 *          the entries are moved in the page. A missing entry (module off, no permission) is skipped.
 */
(function () {
	function dolifarmMoveTopMenu() {
		var order = ['dolifarm', 'mrp', 'products', 'companies'];
		var prev = document.getElementById('mainmenutd_home');
		if (!prev) {
			return;
		}
		for (var i = 0; i < order.length; i++) {
			var entry = document.getElementById('mainmenutd_' + order[i]);
			if (!entry || entry.parentNode !== prev.parentNode) {
				continue;
			}
			if (prev.nextElementSibling !== entry) {
				prev.parentNode.insertBefore(entry, prev.nextElementSibling);
			}
			prev = entry;
		}
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', dolifarmMoveTopMenu);
	} else {
		dolifarmMoveTopMenu();
	}
})();
