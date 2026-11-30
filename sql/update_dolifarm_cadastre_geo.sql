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

-- Automatic search of the polygon of the plots in the cadastre: state of the search on the plot, date of the complete
-- reading of the sheets of a comune. The error "duplicate column" is ignored when they exist
ALTER TABLE llx_dolifarm_plot ADD COLUMN cadastre_geo_status smallint DEFAULT 0;
ALTER TABLE llx_dolifarm_plot ADD COLUMN cadastre_geo_note varchar(255) DEFAULT NULL;
ALTER TABLE llx_dolifarm_plot ADD COLUMN cadastre_geo_date datetime DEFAULT NULL;
ALTER TABLE llx_dolifarm_c_cadastral_comune ADD COLUMN sheets_date datetime DEFAULT NULL;
