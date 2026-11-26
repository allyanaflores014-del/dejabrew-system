// Automatically dismisses profile update notifications after they have been read.
(function () {
    var notification = document.querySelector('.profile-toast');
    if (!notification) return;

    window.setTimeout(function () {
        notification.classList.add('is-hiding');
        notification.style.opacity = '0';
        notification.style.transform = 'translateY(-8px)';
        window.setTimeout(function () {
            if (notification.parentNode) notification.parentNode.removeChild(notification);
        }, 250);
    }, 3500);
})();
