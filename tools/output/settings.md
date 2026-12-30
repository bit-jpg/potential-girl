
Admin settings (adminsettings.php) — the page behind the topbar
settings gear (there is no sidebar Settings item). Preferences (site theme,
seasonal theme modetheme) are this site's own, stored separately
from the student site's in localStorage; see
resourcesphp_scriptssettings_panel.php. No form is submitted:
settings.js applies every change live. The reduce-motion toggle
is omitted here (see settings_controls_markup()).

Guarded by admin_guard() like every other panel page.

