-- Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU Affero General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU Affero General Public License for more details.
--
-- You should have received a copy of the GNU Affero General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- Sheets (fogli) of the Italian cadastre, read from the public WFS of the Agenzia delle Entrate to find the parcels of the plots.
-- Public data shared by all the entities: no entity column.
CREATE TABLE IF NOT EXISTS llx_dolifarm_cadastral_sheet(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	zoning_ref varchar(16) NOT NULL,
	comune_code varchar(4) NOT NULL,
	section varchar(1) DEFAULT '' NOT NULL,
	sheet varchar(4) NOT NULL,
	annex varchar(1) DEFAULT '' NOT NULL,
	label varchar(16),
	lat_min double(24,8),
	lon_min double(24,8),
	lat_max double(24,8),
	lon_max double(24,8),
	date_scan datetime
) ENGINE=innodb;
