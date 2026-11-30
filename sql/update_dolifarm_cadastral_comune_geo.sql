-- Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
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
-- along with this program.  If not, see <https://www.gnu.org/licenses/>.

-- Position of the comuni (centre), found once with OpenStreetMap Nominatim to bring the map to a comune; the error
-- "duplicate column" is ignored when they exist
ALTER TABLE llx_dolifarm_c_cadastral_comune ADD COLUMN geo_lat double(24,8) DEFAULT NULL;
ALTER TABLE llx_dolifarm_c_cadastral_comune ADD COLUMN geo_lon double(24,8) DEFAULT NULL;
