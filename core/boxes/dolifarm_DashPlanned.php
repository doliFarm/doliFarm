<?php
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
 * \file    core/boxes/dolifarm_DashPlanned.php
 * \ingroup dolifarm
 * \brief   Widget "Planned in the next 7 days" of the dashboard of doliFarm (also on the other pages with widgets)
 */

dol_include_once('/dolifarm/lib/dolifarm_dashbox.lib.php');

/**
 * Widget "Planned in the next 7 days"
 */
class dolifarm_DashPlanned extends DoliFarmDashBox
{
	public $boxcode = "dolifarmboxdashplanned";
	public $boximg = "fa-calendar-alt";
	public $boxlabel = 'BoxDashPlanned';

	/**
	 * Whether the widget can be used: doliTrace, not in the portfolio (there it is above, with the problems)
	 *
	 * @return	bool
	 */
	protected function isAvailable()
	{
		return isModEnabled('dolitrace') && !dolifarmDashBoxScope()['portfolio'];
	}

	/**
	 * HTML of the box
	 *
	 * @param	array{socid:int,farms:array<int,string>,portfolio:bool,nobusiness:bool,dashboard:bool}	$scope	Farms
	 * @param	int		$max	Rows
	 * @return	string
	 */
	protected function boxHtml($scope, $max)
	{
		global $user, $langs;

		$farms = ($scope['socid'] > 0 && isset($scope['farms'][$scope['socid']]) ? array($scope['socid'] => $scope['farms'][$scope['socid']]) : $scope['farms']);
		return dolifarmDashboardPlannedHtml(dolifarmDashboardPlanned($this->db, $user, $langs, array_keys($farms), 7, $max), $farms, $langs);
	}
}
