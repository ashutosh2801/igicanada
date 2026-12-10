<style>
    /* Toast notifications: bottom centre (1 inch above the bottom), solid red with white text. */
    .fi-no.fi-vertical-align-end {
        bottom: 1in;
    }

    .fi-no .fi-no-notification:not(.fi-inline) {
        max-width: 28rem;
        background: #b91c1c !important; /* red-700 */
        border-radius: 0.875rem;
        box-shadow: 0 20px 50px -12px rgba(0, 0, 0, 0.45), 0 0 0 1px rgba(127, 29, 29, 0.6) !important;
        padding: 1.125rem 1.25rem;
    }

    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-title {
        color: #ffffff !important;
        font-size: 1rem;
        font-weight: 600;
    }

    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-body,
    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-date {
        color: rgba(255, 255, 255, 0.9) !important;
        font-size: 0.9rem;
    }

    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-icon,
    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-close-btn,
    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-close-btn svg {
        color: #ffffff !important;
    }

    .fi-no .fi-no-notification:not(.fi-inline) .fi-no-notification-close-btn:hover {
        background: rgba(255, 255, 255, 0.15);
    }

    /* Action buttons/links inside a toast stay readable on red. */
    .fi-no .fi-no-notification:not(.fi-inline) .fi-link {
        color: #ffffff !important;
        text-decoration: underline;
    }
</style>
