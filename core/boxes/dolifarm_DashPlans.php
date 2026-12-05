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
 * \file    core/boxes/dolifarm_DashPlans.php
 * \ingroup dolifarm
 * \brief   Widget "Production plans in progress" of the dashboard of doliFarm (also on the other pages with widgets)
 */

dol_include_once('/dolifarm/lib/dolifarm_dashbox.lib.php');

/**
 * Widget "Production plans in progress"
 */
class dolifarm_DashPlans extends DoliFarmDashBox
{
	public $boxcode = "dolifarmboxdashplans";
	public $boximg = "fa-clipboard-list";
	public $boxlabel = 'DashPlansTitle';

	/**
	 * Whether the widget can be used: doliTrace
	 *
	 * @return	bool
	 */
	protected function isAvailable()
	{
		return isModEnabled('dolitrace');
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
		global $user;

		$socids = ($scope['socid'] > 0 ? array($scope['socid']) : array_keys($scope['farms']));
		return dolifarmDashboardPlansHtml(dolifarmDashboardPlans($this->db, $user, $socids, $max), (int) $scope['socid'], $GLOBALS['langs']);
	}

	/**
	 * Link of the title: the list of the plans in progress
	 *
	 * @param	array{socid:int,farms:array<int,string>,portfolio:bool,nobusiness:bool,dashboard:bool}	$scope	Farms
	 * @return	string
	 */
	protected function boxLink($scope)
	{
		return dol_buildpath('/dolitrace/dolitracecropplan_list.php', 1).'?mainmenu=dolifarm&search_status=1'.($scope['socid'] > 0 ? '&search_fk_soc='.((int) $scope['socid']) : '');
	}
}
