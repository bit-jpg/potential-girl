// Front-end behaviour shared by the login and registration pages:
//   1. Background photo slideshow (paused for reduced-motion users)
//   2. Animated page transitions for links marked data-transition
//      (fetch the target page and swap its .panel-content, no reload)
//   3. Show/hide password toggles
//   4. Password-match check on the registration form's account step
//      (the server re-validates everything; this is only early feedback)
// Handlers use event delegation on `document`, so they keep working
// after a transition swaps the panel contents.

document.addEventListener("DOMContentLoaded", function () {
    const prefersReducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)",
    ).matches;

    // --- 1. Background slideshow (auto-advance every 5 seconds) ---
    const slides = document.querySelectorAll(".bg-slide");
    let currentSlide = 0;

    if (slides.length > 1 && !prefersReducedMotion) {
        setInterval(function () {
            slides[currentSlide].classList.remove("active");
            currentSlide = (currentSlide + 1) % slides.length;
            slides[currentSlide].classList.add("active");
        }, 5000);
    }

    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    let navigating = false;

    // --- 2. Page transitions: fetch the target, swap .panel-content, push history ---
    async function swapPage(url, pushHistory) {
        const target = new URL(url, window.location.href);
        const content = document.querySelector(".panel-content");
        if (!content) {
            window.location.href = target.href;
            return;
        }

        const exitTime = prefersReducedMotion ? 0 : 240;
        navigating = true;
        content.classList.add("is-leaving");

        try {
            const response = await fetch(target.href);
            if (!response.ok) throw new Error("Page request failed");

            const doc = new DOMParser().parseFromString(
                await response.text(),
                "text/html",
            );
            const nextContent = doc.querySelector(".panel-content");
            if (!nextContent) throw new Error("Page content not found");

            await wait(exitTime);

            content.innerHTML = nextContent.innerHTML;
            document.body.className = doc.body.className;
            document.title = doc.title;

            if (pushHistory) {
                window.history.pushState({ page: target.href }, "", target.href);
            }

            content.classList.remove("is-leaving");
            content.classList.add("is-entering");
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    content.classList.remove("is-entering");
                    const firstField = content.querySelector("input");
                    if (firstField) firstField.focus({ preventScroll: true });
                });
            });
        } catch (error) {
            window.location.href = target.href;
            return;
        } finally {
            if (!prefersReducedMotion) await wait(320);
            navigating = false;
        }
    }

    function isPlainClick(event) {
        return (
            event.button === 0 &&
            !event.metaKey &&
            !event.ctrlKey &&
            !event.shiftKey &&
            !event.altKey
        );
    }

    // --- 3. Delegated clicks: password toggles, reset link, transition links ---
    document.addEventListener("click", function (event) {
        const toggle = event.target.closest(".toggle-password");
        if (toggle) {
            const input = toggle.parentElement.querySelector("input");
            if (!input) return;

            const isPassword = input.getAttribute("type") === "password";
            input.setAttribute("type", isPassword ? "text" : "password");
            toggle.setAttribute("aria-pressed", String(isPassword));

            const icon = toggle.querySelector("i");
            if (icon) {
                icon.classList.toggle("fa-eye", !isPassword);
                icon.classList.toggle("fa-eye-slash", isPassword);
            }
            return;
        }

        const resetLink = event.target.closest("#resetPasswordLink");
        if (resetLink) {
            event.preventDefault();
            alert("Password reset is currently unavailable in this prototype.");
            return;
        }

        const pageLink = event.target.closest("a[data-transition]");
        if (pageLink && isPlainClick(event)) {
            event.preventDefault();
            if (navigating || new URL(pageLink.href).pathname === window.location.pathname) {
                return;
            }
            swapPage(pageLink.href, true);
        }
    });

    // --- 4. Registration form submit: early password-match feedback ---
    document.addEventListener("submit", function (event) {
        if (event.target.id !== "registerForm") return;

        // Going back a step (or clearing the form) should never be
        // blocked by the password check.
        if (event.submitter && (event.submitter.value === "back" || event.submitter.value === "clear")) return;

        const password = document.getElementById("regPassword");
        const confirm = document.getElementById("regConfirmPassword");

        if (password && confirm && password.value !== confirm.value) {
            event.preventDefault();
            alert("Passwords do not match.");
            confirm.focus();
        }
    });

    // Browser Back/Forward: swap the panel to the URL in the address bar.
    window.addEventListener("popstate", function () {
        swapPage(window.location.href, false);
    });
});
