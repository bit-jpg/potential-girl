
Shared site settings (student settings.php + adminsettings.php).

Each site keeps its own independent preferences in localStorage
("bct-settings-student-v1"  "bct-settings-admin-v1"), so changing
the theme on the student site does not follow to the admin site.
A site with no saved key yet seeds from the legacy shared key
("bct-settings-v1") once; after that the two diverge.
theme        "light" | "dark" | "system" (system = follow the OS
prefers-color-scheme, e.g. Windows lightdark mode)
reduceMotion boolean (defaults to the OS prefers-reduced-motion
setting until the user makes an explicit choice;
the toggle is only offered on the student site)
seasonalMode "off" | "auto" | "manual" (default "auto")
seasonalTheme seasonal theme id used in manual mode ("christmas")

"auto" seasonal themes switch on by date: Christmas is active for
Christmas week (Dec 20-27). "manual" keeps the chosen theme on all
year; "off" disables seasonal themes entirely. The resolved theme
lands on <html> as data-seasonal ("christmas" | "none").

settings_init_script() must run in <head> before the stylesheets so
the resolved thememotionseasonal are on <html> at first paint (no
flash of the wrong theme). settings.css redefines the student
(--ink etc.) and admin (--admin- etc.) tokens under
html[data-theme-resolved="dark"] and html[data-seasonal="christmas"],
and kills transitionsanimations under html[data-motion="reduce"].
resourcesjssettings.js keeps the controls in sync and listens for
OS thememotion changes.

Tiny synchronous <head> script resolving the saved preferences onto
<html> (data-theme = preference, data-theme-resolved = lightdark
actually rendered, data-motion = "reduce" | "full", data-seasonal =
"christmas" | "none"). $site selects this site's own storage key
("student" default, or "admin"); settings.js must load with the
matching data-settings-site attribute (see the script tags).

Settings page sections shared by student settings.php and
adminsettings.php. One settings page per site, so the idsnames
are fixed; resourcesjssettings.js binds [data-settings-]
elements and applies changes live (nothing is submitted).

$includeReduceMotion is false on the admin site for now: it has no
animations to reduce, so the toggle is omitted there (the shared
preference itself stays in settings.jssettings.css, ready to be
switched back on if feedback asks for it).

