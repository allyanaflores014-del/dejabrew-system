// staff-profile.js
// Small helper for staff-profile.php.
// The sidebar dropdown link "Change Password" opens staff-profile.php#change-password.
// The page scrolls to that card, and here the cursor is also put in its first field.

(function () {
    if (window.location.hash === '#change-password') {
        var field = document.getElementById('current-password');
        if (field) {
            field.focus();
        }
    }
})();