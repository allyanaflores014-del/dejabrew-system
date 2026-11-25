// Customer account dropdown.
// Event delegation keeps this working even when the shared header is included mid-page.
(function () {
  "use strict";

  const triggerSelector = "#account-trigger";
  const dropdownSelector = "#account-dropdown";

  function closeDropdown(trigger, dropdown) {
    if (!trigger || !dropdown) return;
    dropdown.hidden = true;
    trigger.setAttribute("aria-expanded", "false");
  }

  document.addEventListener("click", function (event) {
    const trigger = event.target.closest(triggerSelector);
    const dropdown = document.querySelector(dropdownSelector);

    if (!dropdown) return;

    const accountMenu = event.target.closest(".account-menu");

    if (trigger) {
      const willOpen = dropdown.hidden;
      dropdown.hidden = !willOpen;
      trigger.setAttribute("aria-expanded", String(willOpen));
      return;
    }

    if (!accountMenu) {
      closeDropdown(document.querySelector(triggerSelector), dropdown);
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key !== "Escape") return;

    const trigger = document.querySelector(triggerSelector);
    const dropdown = document.querySelector(dropdownSelector);

    if (trigger && dropdown && !dropdown.hidden) {
      closeDropdown(trigger, dropdown);
      trigger.focus();
    }
  });
})();
