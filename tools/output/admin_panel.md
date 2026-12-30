
Shared admin panel shell (sidebar, topbar, scripts) for pages in
admin. Extracted from index.php so every module page renders the
same role-aware chrome. Callers must session_start() first and
require admin_roles.php before this file.

Navigation is filtered by capability: an item only appears when the
signed-in role holds one of its caps (admin_can()); the null-cap
item (Dashboard) is shown to every role. Settings is deliberately
not a sidebar item — it is reached from the topbar gear only.
Items whose pages do not exist yet keep href="#" + .is-soon
("coming soon"); admin_panel_scripts() stops those links from
navigating.

The topbar also carries the settings gear (between the bell and
the signed-in user), linking to the shared settings page
(adminsettings.php, controls from settings_panel.php, behaviour
from settings.js, which admin_panel_scripts() loads). Panel pages
must additionally call settings_init_script() in <head> and load
settings.css after admin.css (see settings_panel.php).

Sidebar items visible to a role. "caps" is an any-of capability list;
null means always visible (Dashboard).

