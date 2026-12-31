// FAQ keyword filter (faq.php): hides questions that do not match
// and opens matches while searching. Clearing the box restores
// every question. Without JavaScript all answers stay listed.

document.addEventListener("DOMContentLoaded", function () {
    const input = document.getElementById("faqSearchInput");
    const noResults = document.getElementById("faqNoResults");
    const items = document.querySelectorAll(".faq-item");
    if (!input || items.length === 0) return;

    input.addEventListener("input", function () {
        const query = input.value.trim().toLowerCase();
        let visible = 0;

        items.forEach(function (item) {
            const matches = query === "" ||
                item.textContent.toLowerCase().includes(query);
            item.hidden = !matches;
            if (matches) {
                visible++;
                if (query !== "") item.open = true;
            }
        });

        if (noResults) noResults.hidden = visible !== 0;
    });
});
