# WP Internal Messenger

A lightweight, AJAX-driven internal messaging system for WordPress. This plugin allows registered users to send private messages to one another directly from the WordPress Dashboard or the Frontend.

## Features

*   **Dual Interface:** Fully functional in both the WP Admin Dashboard and the Frontend (via shortcode).
*   **AJAX-Powered:** Send, read, and reply to messages without page reloads.
*   **Threaded Conversations:** View full message history in a chat-like interface.
*   **Folders:** Organized Inbox, Sent, and Archive views.
*   **Notifications:** Real-time unread message count badge on the WordPress Admin Bar.
*   **Secure:** Implements WordPress nonces, sanitization, and database preparation for security.
*   **Responsive UI:** Built with Flexbox and FontAwesome for a clean look on all devices.

## Installation

1.  Download the repository.
2.  Upload the `wp-internal-messenger` folder to your `/wp-content/plugins/` directory.
3.  Activate the plugin through the **Plugins** menu in WordPress.
4.  *Optional:* To allow users to message from the frontend, create a new page and add the shortcode below.

## Usage

### Admin Dashboard
Once activated, a new menu item **"Messages"** will appear in the admin sidebar. Users can access their inbox and compose messages here.

### Frontend Implementation
To display the messenger on the frontend of your site, place the following shortcode on any page:

```shortcode
[wp_internal_messenger]
```
### Admin Bar Notifications
When a user is logged in, an envelope icon will appear in the top Admin Bar. If there are unread messages, a red badge with the count will be displayed. Clicking this icon redirects the user to the internal messenger page.

### Screenshots
(You can add screenshots of your plugin here later, e.g., ![][screenshot.png])

### Technical Details

**Database:** Creates a custom table wp_wp_internal_messages upon activation to store messages efficiently.
**Assets:** Loads FontAwesome 6 (CDN) and jQuery.
**Compatibility:** Works with standard WordPress user accounts.

### Contributing
Pull requests are welcome. For major changes, please open an issue first to discuss what you would like to change.

### License
MIT © 2025 Bhupal Sapkota
