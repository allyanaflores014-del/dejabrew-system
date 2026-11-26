// Shows or hides password fields on the customer and staff profile pages.
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-password-toggle]');
    if (!button) return;

    var fieldId = button.getAttribute('data-password-toggle');
    var passwordField = document.getElementById(fieldId);
    if (!passwordField) return;

    var showPassword = passwordField.type === 'password';
    passwordField.type = showPassword ? 'text' : 'password';
    button.classList.toggle('is-visible', showPassword);
    button.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
    button.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
});
