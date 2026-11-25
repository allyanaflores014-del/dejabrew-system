// Show / Hide password buttons (swaps eye.svg <-> eye-off.svg)
var buttons = document.querySelectorAll(".toggle");
for (var i = 0; i < buttons.length; i++) {
  buttons[i].addEventListener("click", function () {
    var input = document.getElementById(this.getAttribute("data-target"));
    var icon = this.querySelector("img");
    var hidden = input.type === "password";
    input.type = hidden ? "text" : "password";
    icon.src = hidden ? "login_assets/eye-off.svg" : "login_assets/eye.svg";
    this.setAttribute("aria-label", hidden ? "Hide password" : "Show password");
  });
}

// Lockout countdown: PHP puts the seconds left in data-lock on the error message.
// If it is more than 0, count down every second and keep the Sign In button disabled.
// When it reaches 0, the message is cleared and the button works again.
var errorBox = document.getElementById("password-error");
var signInButton = document.getElementById("submit-btn");
if (errorBox && signInButton) {
  var secondsLeft = parseInt(errorBox.getAttribute("data-lock"), 10) || 0;

  if (secondsLeft > 0) {
    signInButton.disabled = true;

    var timer = setInterval(function () {
      secondsLeft--;
      if (secondsLeft > 0) {
        errorBox.textContent = "Too many failed attempts. Try again in " + secondsLeft + " seconds.";
      } else {
        clearInterval(timer);
        errorBox.textContent = "";
        signInButton.disabled = false;
      }
    }, 1000);
  }
}