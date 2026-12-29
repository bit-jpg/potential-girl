// Main lobby (index.php) behaviour:
//   1. Hamburger button opens/closes the navigation drawer
//      (scrim click and Escape close it too).
//   2. Placeholder quick links ("#", targets not built yet) are
//      neutralised so they don't jump to the top of the page.

document.addEventListener("DOMContentLoaded", function () {
    const toggle = document.getElementById("menuToggle");
    const closeBtn = document.getElementById("menuClose");
    const drawer = document.getElementById("dashDrawer");
    const scrim = document.getElementById("dashScrim");

    function setDrawerOpen(open) {
        if (!drawer || !toggle) return;
        drawer.classList.toggle("is-open", open);
        drawer.setAttribute("aria-hidden", String(!open));
        if ("inert" in drawer) drawer.inert = !open;
        toggle.setAttribute("aria-expanded", String(open));
        toggle.setAttribute("aria-label", open ? "Close navigation menu" : "Open navigation menu");
        if (scrim) scrim.hidden = !open;
        toggle.querySelector("i")?.classList.toggle("fa-xmark", open);
        toggle.querySelector("i")?.classList.toggle("fa-bars", !open);
        if (open) {
            closeBtn?.focus({ preventScroll: true });
        } else {
            toggle.focus({ preventScroll: true });
        }
    }

    function isDrawerOpen() {
        return drawer?.classList.contains("is-open") ?? false;
    }

    toggle?.addEventListener("click", function () {
        setDrawerOpen(!isDrawerOpen());
    });
    closeBtn?.addEventListener("click", function () {
        setDrawerOpen(false);
    });
    scrim?.addEventListener("click", function () {
        setDrawerOpen(false);
    });
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && isDrawerOpen()) {
            setDrawerOpen(false);
        }
    });
    drawer?.addEventListener("click", function (event) {
        if (event.target.closest("a")) {
            setDrawerOpen(false);
        }
    });

    // Quick Links whose pages don't exist yet point at "#": stop the
    // jump-to-top until a real URL replaces the placeholder href.
    document.addEventListener("click", function (event) {
        const placeholder = event.target.closest(".quick-link-placeholder");
        if (placeholder && placeholder.getAttribute("href") === "#") {
            event.preventDefault();
        }
    });
});
