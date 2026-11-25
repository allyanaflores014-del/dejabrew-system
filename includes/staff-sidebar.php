<?php
// Shared staff sidebar (used by staff-orders.php, staff-menu.php and staff-profile.php)
require_once __DIR__ . '/config.php';   // makes sure the session is started

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$staffName = $_SESSION['user']['username'] ?? 'Staff';
$staffEmail = $_SESSION['user']['email'] ?? '';

// Screen width (px) where the sidebar turns into a top bar. staff-menu.css switches at 820px,
// the other staff pages switch at 900px. The dropdown must open downward once the bar is on top.
$barBreakpoint = ($currentPage === 'staff-menu.php') ? 820 : 900;
?>
<!-- SIDEBAR (dark) -->
<aside class="staff-sidebar">

    <nav class="staff-nav" aria-label="Staff navigation">
        <a href="staff-orders.php" class="staff-nav-link<?= $currentPage === 'staff-orders.php' ? ' is-active' : '' ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"></path>
                <polyline points="14 3 14 9 20 9"></polyline>
                <line x1="8" y1="13" x2="16" y2="13"></line>
                <line x1="8" y1="17" x2="14" y2="17"></line>
            </svg>
            <span>Orders</span>
        </a>

        <a href="staff-menu.php" class="staff-nav-link<?= $currentPage === 'staff-menu.php' ? ' is-active' : '' ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
            </svg>
            <span>Menu</span>
        </a>
    </nav>

    <!-- Staff account (bottom). Click it to open the dropdown: My Profile, Change Password, Logout. -->
    <div class="staff-account" id="staff-account">
        <button type="button" class="staff-account-btn" id="staff-account-btn" aria-haspopup="menu"
            aria-expanded="false" aria-controls="staff-logout-pop">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <circle cx="12" cy="10" r="3"></circle>
                <path d="M6.2 18.5a7 7 0 0 1 11.6 0"></path>
            </svg>
            <span class="staff-account-text">
                <span class="staff-account-name"><?= htmlspecialchars($staffName, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="staff-account-email"><?= htmlspecialchars($staffEmail, ENT_QUOTES, 'UTF-8') ?></span>
            </span>
            <svg class="staff-account-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                aria-hidden="true">
                <polyline points="18 15 12 9 6 15"></polyline>
            </svg>
        </button>

        <!-- The dropdown is placed after the button so the Tab key goes from the button into the menu. -->
        <div class="staff-logout-pop" id="staff-logout-pop" role="menu" aria-labelledby="staff-account-btn" hidden>
            <a href="staff-profile.php" class="staff-menu-item" role="menuitem"<?= $currentPage === 'staff-profile.php' ? ' aria-current="page"' : '' ?>>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                My Profile
            </a>
            <a href="staff-profile.php#change-password" class="staff-menu-item" role="menuitem">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                Change Password
            </a>
            <a href="logout.php" class="staff-menu-item staff-menu-item-logout" role="menuitem">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
                Logout
            </a>
        </div>
    </div>

</aside>

<style>
    .staff-account {
        position: relative;
        display: block;
    }

    .staff-account-btn {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        padding: 8px;
        border: none;
        border-radius: 10px;
        background: none;
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }

    .staff-account-btn:hover,
    .staff-account-btn[aria-expanded="true"] {
        background: rgba(255, 255, 255, 0.1);
    }

    .staff-account-btn:focus-visible {
        outline: 2px solid var(--caramel);
        outline-offset: 2px;
    }

    .staff-account-text {
        display: flex;
        flex-direction: column;
        min-width: 0;
        flex: 1;
    }

    .staff-account-name {
        font-size: 0.8rem;
        font-weight: 500;
    }

    .staff-account-email {
        font-size: 0.7rem;
        opacity: 0.7;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Small arrow that flips when the dropdown is open */
    .staff-account-chevron {
        flex-shrink: 0;
        opacity: 0.7;
        transition: transform 0.2s;
    }

    .staff-account-btn[aria-expanded="true"] .staff-account-chevron {
        transform: rotate(180deg);
    }

    /* The dropdown (opens above the account button on the desktop sidebar) */
    .staff-logout-pop {
        position: absolute;
        left: 0;
        right: 0;
        bottom: calc(100% + 8px);
        z-index: 20;
        padding: 6px;
        border: 1px solid var(--border);
        border-radius: 12px;
        background: var(--card);
        color: var(--text-dark);
        box-shadow: 0 10px 28px rgba(0, 0, 0, 0.3);
    }

    .staff-menu-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 500;
        color: var(--text-dark);
    }

    .staff-menu-item:hover,
    .staff-menu-item:focus-visible {
        background: #efeae1;
        outline: none;
    }

    .staff-menu-item:focus-visible {
        box-shadow: inset 0 0 0 2px var(--caramel);
    }

    .staff-menu-item[aria-current="page"] {
        color: var(--caramel-dark);
    }

    .staff-menu-item-logout {
        margin-top: 4px;
        border-top: 1px solid var(--border);
        border-top-left-radius: 0;
        border-top-right-radius: 0;
        color: #8f3a2e;
    }

    /* When the sidebar becomes a top bar, the dropdown opens downward under the account icon */
    @media (max-width: <?= (int) $barBreakpoint ?>px) {
        .staff-logout-pop {
            top: calc(100% + 8px);
            bottom: auto;
            left: auto;
            right: 0;
            width: 210px;
        }

        .staff-account-chevron {
            display: none;
        }
    }
</style>

<script>
    (function () {
        var button = document.getElementById('staff-account-btn');
        var popup = document.getElementById('staff-logout-pop');
        var items = Array.prototype.slice.call(popup.querySelectorAll('[role="menuitem"]'));

        function setOpen(open) {
            popup.hidden = !open;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        // Click the account section: open or close the dropdown
        button.addEventListener('click', function (event) {
            event.stopPropagation();
            setOpen(popup.hidden);
        });

        // Click anywhere outside: close it
        document.addEventListener('click', function (event) {
            if (!popup.hidden && !popup.contains(event.target)) setOpen(false);
        });

        // Escape closes it and puts the focus back on the account button
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !popup.hidden) {
                setOpen(false);
                button.focus();
            }
        });

        // Arrow Down / Arrow Up on the button opens the menu and focuses an item
        button.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                setOpen(true);
                (event.key === 'ArrowDown' ? items[0] : items[items.length - 1]).focus();
            }
        });

        // Keyboard moves inside the menu
        popup.addEventListener('keydown', function (event) {
            var index = items.indexOf(document.activeElement);

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                items[(index + 1) % items.length].focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                items[(index - 1 + items.length) % items.length].focus();
            } else if (event.key === 'Home') {
                event.preventDefault();
                items[0].focus();
            } else if (event.key === 'End') {
                event.preventDefault();
                items[items.length - 1].focus();
            } else if (event.key === 'Tab' && !event.shiftKey && index === items.length - 1) {
                // Tabbing out of the last item closes the menu
                setOpen(false);
                button.focus();
            }
        });
    })();
</script>