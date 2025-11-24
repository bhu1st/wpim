<?php
/**
 * Plugin Name: WP Internal Messenger
 * Plugin URI: https://github.com/bhu1st/wpim
 * Description: Internal messaging system. Works in WP Admin and Frontend (via shortcode).
 * Version: 1.0.0
 * Author: Bhupal Sapkota
 * Author URI: https://www.bhupalsapkota.com
 * License: MIT
 * Requires at least: 6.8.3
 * Tested up to: 6.8.3
 */

if (!defined('ABSPATH')) exit;

class WP_Internal_Messenger {

    private $table_name;

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'wp_internal_messages';

        // Installation
        register_activation_hook(__FILE__, array($this, 'create_table'));
        
        // Menu
        add_action('admin_menu', array($this, 'register_admin_menu'));

        // Assets
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        
        // UI Output
        add_shortcode('wp_internal_messenger', array($this, 'render_shortcode'));

        // Admin Bar
        add_action('admin_bar_menu', array($this, 'add_toolbar_item'), 999);
        add_action('wp_head', array($this, 'admin_bar_css'));
        add_action('admin_head', array($this, 'admin_bar_css'));

        // AJAX Handlers
        add_action('wp_ajax_wpim_get_messages', array($this, 'ajax_get_messages'));
        add_action('wp_ajax_wpim_get_thread', array($this, 'ajax_get_thread'));
        add_action('wp_ajax_wpim_send_message', array($this, 'ajax_send_message'));
        add_action('wp_ajax_wpim_archive_message', array($this, 'ajax_archive_message'));
    }

    /**
     * 1. Database Setup
     */
    public function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $this->table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            thread_id varchar(50) NOT NULL,
            sender_id bigint(20) NOT NULL,
            recipient_id bigint(20) NOT NULL,
            subject text NOT NULL,
            message longtext NOT NULL,
            is_read tinyint(1) DEFAULT 0,
            is_archived_recipient tinyint(1) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * 2. Admin Menu Registration
     */
    public function register_admin_menu() {
        add_menu_page(
            'Messages', 
            'Messages', 
            'read', 
            'wp-internal-messenger', 
            array($this, 'render_admin_page'), 
            'dashicons-email', 
            25
        );
    }

    /**
     * 3. Enqueue Scripts & Styles
     */
    
    // Frontend: Load everything
    public function enqueue_frontend_assets() {
        if ( is_user_logged_in() ) {
            wp_enqueue_script('jquery');
            wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css');
        }
    }

    // Backend: Load CSS globally, Load JS only on plugin page
    public function enqueue_admin_assets($hook) {
        wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css');

        if ( $hook === 'toplevel_page_wp-internal-messenger' ) {
            wp_enqueue_script('jquery');
        }
    }

    // Inline CSS for the specific Admin Bar Icon/Badge
    public function admin_bar_css() {
        if (is_user_logged_in()) {
            echo '<style>
                /* Force FontAwesome for the icon */
                #wp-admin-bar-wpim_messages .ab-icon:before { 
                    content: "\f0e0" !important; 
                    font-family: "Font Awesome 6 Free" !important; 
                    font-weight: 900 !important; 
                    font-size: 16px;
                }
                /* Badge Styling */
                .wpim-badge { 
                    background: #d63638; 
                    color: #fff; 
                    border-radius: 10px !important; 
                    padding: 1px 6px !important; 
                    font-size: 10px !important; 
                    position: absolute !important; 
                    top: 5px !important; 
                    right: -11px !important; 
                    line-height: 1.2 !important; 
                    font-weight: bold !important;
                    z-index: 99;
                }
            </style>';
        }
    }

    /**
     * 4. Admin Bar Notification
     */
    public function add_toolbar_item($wp_admin_bar) {
        if (!is_user_logged_in()) return;

        global $wpdb;
        $user_id = get_current_user_id();
        
        if($wpdb->get_var("SHOW TABLES LIKE '$this->table_name'") != $this->table_name) return;

        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $this->table_name WHERE recipient_id = %d AND is_read = 0 AND is_archived_recipient = 0", $user_id));

        $title = '<span class="ab-icon"></span> <span class="ab-label">Messages</span>';
        if ($count > 0) {
            $title .= ' <span class="wpim-badge">' . $count . '</span>';
        }

        $href = admin_url('admin.php?page=wp-internal-messenger');

        $wp_admin_bar->add_node(array(
            'id'    => 'wpim_messages',
            'title' => $title,
            'href'  => $href,
            'meta'  => array('title' => 'Internal Messages')
        ));
    }

    /**
     * 5. Render Wrappers
     */
    public function render_admin_page() {
        echo '<div class="wrap">';
        echo '<h1 class="wp-heading-inline">Internal Messages</h1>';
        echo '<hr class="wp-header-end">';
        echo $this->get_messenger_interface(); 
        echo '</div>';
    }

    public function render_shortcode() {
        ob_start();
        echo $this->get_messenger_interface();
        return ob_get_clean();
    }

    /**
     * 6. The Main UI Logic
     */
    private function get_messenger_interface() {
        if (!is_user_logged_in()) {
            return '<p>Please login to view messages.</p>';
        }

        $users = get_users(array('exclude' => array(get_current_user_id())));
        
        ob_start();
        ?>
        <!-- CSS Styles -->
        <style>
            .wpim-container * { box-sizing: border-box; }
            .wpim-container { display: flex; border: 1px solid #ccd0d4; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; min-height: 600px; background: #fff; margin-top: 20px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
            .wpim-sidebar { width: 220px; background: #f6f7f7; border-right: 1px solid #ccd0d4; padding: 0; flex-shrink: 0; }
            .wpim-content { flex: 1; padding: 20px; position: relative; background: #fff; overflow: hidden; }
            
            /* Navigation */
            .wpim-nav-item { display: block; padding: 15px 20px; cursor: pointer; color: #50575e; text-decoration: none; border-bottom: 1px solid #eee; transition: 0.2s;}
            .wpim-nav-item:hover { background: #fff; color: #2271b1; }
            .wpim-nav-item.active { background: #fff; color: #2271b1; border-left: 4px solid #2271b1; font-weight: 600; }
            .wpim-nav-item i { margin-right: 10px; width: 20px; text-align: center; }
            .wpim-compose-btn { padding: 15px 20px; background: transparent; }
            .wpim-btn-compose { display: block; width: 100%; text-align: center; background: #2271b1; color: #fff; padding: 10px; border-radius: 3px; border: none; cursor: pointer; font-size: 14px; }
            .wpim-btn-compose:hover { background: #135e96; color: white; }

            /* Message List */
            .wpim-msg-list-item { display: flex; justify-content: space-between; align-items: center; padding: 15px; border-bottom: 1px solid #f0f0f1; cursor: pointer; transition: background 0.1s; }
            .wpim-msg-list-item:hover { background: #f6f7f7; }
            .wpim-msg-list-item.unread { font-weight: 700; background: #f0f6fc; border-left: 3px solid #2271b1; }
            .wpim-sender { width: 20%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #3c434a; }
            .wpim-subject { width: 60%; padding: 0 15px; color: #3c434a; }
            .wpim-date { width: 20%; text-align: right; font-size: 12px; color: #646970; }

            /* Single Thread View Layout */
            #wpim-view-single { display: none; height: 100%; flex-direction: column; }
            
            .wpim-single-header { 
                flex-shrink: 0; 
                margin-bottom: 20px; 
                display: flex; 
                justify-content: space-between; 
                align-items: center; 
                border-bottom: 1px solid #eee; 
                padding-bottom: 15px; 
                width: 100%;
            }

            .wpim-thread-scroll { 
                flex: 1; 
                overflow-y: auto; 
                padding-right: 10px; 
                margin-bottom: 20px;
                width: 100%;
            }

            .wpim-reply-box { 
                flex-shrink: 0; 
                margin-top: auto; 
                border-top: 1px solid #eee; 
                padding-top: 20px; 
                background: #fff;
                width: 100%;
            }

            .wpim-thread-msg { border: 1px solid #e5e5e5; padding: 15px; margin-bottom: 15px; border-radius: 4px; background: #fff; width: 100%; }
            .wpim-thread-msg.is-me { background: #f0f6fc; border-color: #c5d9ed; margin-left: auto; max-width: 85%; }
            .wpim-thread-msg:not(.is-me) { margin-right: auto; max-width: 85%; }

            .wpim-thread-meta { border-bottom: 1px solid #eee; padding-bottom: 8px; margin-bottom: 8px; color: #646970; font-size: 12px; display: flex; justify-content: space-between; }
            .wpim-thread-body { line-height: 1.5; font-size: 14px; white-space: pre-wrap; color: #3c434a; }
            
            /* Forms */
            .wpim-form-group { margin-bottom: 15px; }
            .wpim-form-group label { display: block; margin-bottom: 5px; font-weight: 600; color: #3c434a; }
            .wpim-form-control { width: 100%; padding: 8px; border: 1px solid #8c8f94; border-radius: 4px; font-size: 14px; }
            .wpim-btn { padding: 8px 15px; background: #2271b1; color: white; border: none; cursor: pointer; border-radius: 4px; font-size: 13px; transition: 0.2s; }
            .wpim-btn:hover { background: #135e96; }
            .wpim-btn-secondary { background: #f6f7f7; color: #2271b1; border: 1px solid #2271b1; }
            .wpim-btn-secondary:hover { background: #f0f0f1; }
            
            /* Loader */
            .wpim-loader { text-align: center; padding: 40px; color: #646970; display:none;}
            
            /* Utilities */
            .hidden { display: none !important; }
        </style>

        <div class="wpim-container">
            <div class="wpim-sidebar">
                <div class="wpim-compose-btn">
                    <button class="wpim-btn-compose" onclick="wpimSwitchTab('compose')"><i class="fa fa-pen"></i> New Message</button>
                </div>
                <div class="wpim-nav-item active" onclick="wpimSwitchTab('inbox')" id="nav-inbox"><i class="fa fa-inbox"></i> Inbox</div>
                <div class="wpim-nav-item" onclick="wpimSwitchTab('sent')" id="nav-sent"><i class="fa fa-paper-plane"></i> Sent</div>
                <div class="wpim-nav-item" onclick="wpimSwitchTab('archive')" id="nav-archive"><i class="fa fa-archive"></i> Archive</div>
            </div>

            <div class="wpim-content">
                
                <!-- Lists -->
                <div id="wpim-view-list">
                    <h2 id="wpim-list-title" style="margin-top:0;">Inbox</h2>
                    <div class="wpim-loader"><i class="fa fa-spinner fa-spin fa-2x"></i></div>
                    <div id="wpim-messages-container"></div>
                </div>

                <!-- Compose View -->
                <div id="wpim-view-compose" class="hidden">
                    <h2 style="margin-top:0;">Compose Message</h2>
                    <form id="wpim-compose-form">
                        <div class="wpim-form-group">
                            <label>To User:</label>
                            <select class="wpim-form-control" name="recipient_id" required>
                                <option value="">Select User...</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u->ID; ?>"><?php echo esc_html($u->display_name); ?> (<?php echo esc_html($u->user_login); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="wpim-form-group">
                            <label>Subject:</label>
                            <input type="text" class="wpim-form-control" name="subject" required>
                        </div>
                        <div class="wpim-form-group">
                            <label>Message:</label>
                            <textarea class="wpim-form-control" name="message" rows="10" required></textarea>
                        </div>
                        <button type="submit" class="wpim-btn"><i class="fa fa-paper-plane"></i> Send Message</button>
                        <button type="button" class="wpim-btn wpim-btn-secondary" onclick="wpimSwitchTab('inbox')">Cancel</button>
                    </form>
                </div>

                <!-- Single Message View -->
                <div id="wpim-view-single" class="hidden">
                    <div class="wpim-single-header">
                        <div>
                            <button class="wpim-btn wpim-btn-secondary" onclick="wpimBackToList()"><i class="fa fa-arrow-left"></i> Back</button>
                        </div>
                        <div>
                            <button class="wpim-btn wpim-btn-secondary" onclick="wpimArchiveCurrent()" id="btn-archive"><i class="fa fa-box-archive"></i> Archive</button>
                        </div>
                    </div>
                    
                    <div class="wpim-thread-scroll" id="wpim-thread-container"></div>
                    
                    <div class="wpim-reply-box">
                        <form id="wpim-reply-form">
                            <input type="hidden" name="thread_id" id="reply_thread_id">
                            <input type="hidden" name="recipient_id" id="reply_recipient_id">
                            <input type="hidden" name="subject" id="reply_subject">
                            <textarea class="wpim-form-control" name="message" rows="3" required placeholder="Write a reply..."></textarea>
                            <br>
                            <button type="submit" class="wpim-btn">Send Reply</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <script>
            var wpimAjaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
            var currentTab = 'inbox';
            var currentThreadId = 0;
            var currentUser = <?php echo get_current_user_id(); ?>;

            jQuery(document).ready(function($) {
                // If we are on the messaging page, load inbox
                if($('#wpim-messages-container').length) {
                    wpimLoadMessages('inbox');
                }

                $('#wpim-compose-form').on('submit', function(e) {
                    e.preventDefault();
                    var btn = $(this).find('button[type="submit"]');
                    btn.prop('disabled', true).text('Sending...');
                    
                    var data = $(this).serialize() + '&action=wpim_send_message';
                    $.post(wpimAjaxUrl, data, function(response) {
                        btn.prop('disabled', false).html('<i class="fa fa-paper-plane"></i> Send Message');
                        if(response.success) {
                            $('#wpim-compose-form')[0].reset();
                            wpimSwitchTab('sent');
                        } else {
                            alert('Error sending message.');
                        }
                    });
                });

                $('#wpim-reply-form').on('submit', function(e) {
                    e.preventDefault();
                    var btn = $(this).find('button[type="submit"]');
                    var originalText = btn.text();
                    btn.prop('disabled', true).text('Sending...');

                    var data = $(this).serialize() + '&action=wpim_send_message&is_reply=1';
                    $.post(wpimAjaxUrl, data, function(response) {
                        btn.prop('disabled', false).text(originalText);
                        if(response.success) {
                            $('#wpim-reply-form')[0].reset();
                            wpimLoadThread(currentThreadId);
                        }
                    });
                });
            });

            function wpimSwitchTab(tab) {
                currentTab = tab;
                jQuery('.wpim-nav-item').removeClass('active');
                
                jQuery('#wpim-view-list').addClass('hidden');
                jQuery('#wpim-view-compose').addClass('hidden');
                jQuery('#wpim-view-single').addClass('hidden');

                if(tab === 'compose') {
                    jQuery('#wpim-view-compose').removeClass('hidden');
                } else {
                    if(tab === 'inbox') jQuery('#nav-inbox').addClass('active');
                    if(tab === 'sent') jQuery('#nav-sent').addClass('active');
                    if(tab === 'archive') jQuery('#nav-archive').addClass('active');
                    
                    jQuery('#wpim-view-list').removeClass('hidden');
                    jQuery('#wpim-list-title').text(tab.charAt(0).toUpperCase() + tab.slice(1));
                    wpimLoadMessages(tab);
                }
            }

            function wpimLoadMessages(type) {
                jQuery('.wpim-loader').show();
                jQuery('#wpim-messages-container').html('');
                
                jQuery.post(wpimAjaxUrl, { action: 'wpim_get_messages', type: type }, function(response) {
                    jQuery('.wpim-loader').hide();
                    if(response.success) {
                        var html = '';
                        if(response.data.length === 0) {
                            html = '<p style="text-align:center; padding:40px; color:#888;">No messages found.</p>';
                        } else {
                            response.data.forEach(function(msg) {
                                var unreadClass = (msg.is_read == '0' && type == 'inbox') ? 'unread' : '';
                                var displayUser = (type === 'sent') ? 'To: ' + msg.recipient_name : msg.sender_name;
                                var icon = (type === 'sent') ? 'fa-arrow-right' : 'fa-envelope';
                                
                                html += '<div class="wpim-msg-list-item '+unreadClass+'" onclick="wpimLoadThread(\''+msg.thread_id+'\')">';
                                html += '<div class="wpim-sender"><i class="fa '+icon+'" style="font-size:10px; opacity:0.5; margin-right:5px;"></i> '+displayUser+'</div>';
                                html += '<div class="wpim-subject">'+msg.subject+'</div>';
                                html += '<div class="wpim-date">'+msg.date+'</div>';
                                html += '</div>';
                            });
                        }
                        jQuery('#wpim-messages-container').html(html);
                    }
                });
            }

            function wpimLoadThread(threadId) {
                currentThreadId = threadId;
                jQuery('#wpim-view-list').addClass('hidden');
                jQuery('#wpim-view-single').removeClass('hidden');
                jQuery('#wpim-view-single').css('display', 'flex');
                
                jQuery('#wpim-thread-container').html('<div class="wpim-loader" style="display:block"><i class="fa fa-spinner fa-spin"></i> Loading Conversation...</div>');

                jQuery.post(wpimAjaxUrl, { action: 'wpim_get_thread', thread_id: threadId }, function(response) {
                    if(response.success) {
                        var html = '';
                        var messages = response.data.messages;
                        
                        var lastMsg = messages[messages.length - 1];
                        var replyTo = (lastMsg.sender_id == currentUser) ? lastMsg.recipient_id : lastMsg.sender_id;
                        
                        jQuery('#reply_thread_id').val(lastMsg.thread_id);
                        jQuery('#reply_recipient_id').val(replyTo);
                        
                        var subj = lastMsg.subject;
                        if(!subj.startsWith('Re:')) subj = 'Re: ' + subj;
                        jQuery('#reply_subject').val(subj);

                        messages.forEach(function(msg) {
                            var isMe = (msg.sender_id == currentUser) ? 'is-me' : '';
                            var senderName = (msg.sender_id == currentUser) ? 'Me' : msg.sender_name;
                            
                            html += '<div class="wpim-thread-msg '+isMe+'">';
                            html += '<div class="wpim-thread-meta">';
                            html += '<span><strong>'+senderName+'</strong></span>';
                            html += '<span>'+msg.date+'</span>';
                            html += '</div>';
                            html += '<div class="wpim-thread-body">'+msg.message+'</div>';
                            html += '</div>';
                        });

                        jQuery('#wpim-thread-container').html(html);
                        
                        var d = document.getElementById("wpim-thread-container");
                        d.scrollTop = d.scrollHeight;
                    }
                });
            }

            function wpimBackToList() {
                jQuery('#wpim-view-single').addClass('hidden');
                jQuery('#wpim-view-list').removeClass('hidden');
                wpimLoadMessages(currentTab);
            }

            function wpimArchiveCurrent() {
                if(!confirm('Archive this conversation?')) return;
                jQuery.post(wpimAjaxUrl, { action: 'wpim_archive_message', thread_id: currentThreadId }, function(response) {
                    wpimBackToList();
                });
            }
        </script>
        <?php
        return ob_get_clean();
    }

    /**
     * 7. AJAX Logic
     */
    public function ajax_send_message() {
        global $wpdb;
        $user_id = get_current_user_id();
        
        $recipient = intval($_POST['recipient_id']);
        $subject = sanitize_text_field(wp_unslash($_POST['subject']));
        $message = wp_kses_post(wp_unslash($_POST['message']));
        
        $is_reply = isset($_POST['is_reply']) ? true : false;
        $thread_id = isset($_POST['thread_id']) ? sanitize_text_field($_POST['thread_id']) : '';

        if(!$recipient || !$subject || !$message) wp_send_json_error('Missing fields');

        if(!$is_reply) {
            $thread_id = uniqid();
        }

        $wpdb->insert($this->table_name, array(
            'thread_id' => $thread_id,
            'sender_id' => $user_id,
            'recipient_id' => $recipient,
            'subject' => $subject,
            'message' => $message,
            'is_read' => 0,
            'created_at' => current_time('mysql')
        ));
        
        if($is_reply) {
             $wpdb->query($wpdb->prepare(
                "UPDATE $this->table_name SET is_archived_recipient = 0 WHERE thread_id = %s AND recipient_id = %d",
                $thread_id, $recipient
            ));
        }

        wp_send_json_success();
    }

    public function ajax_get_messages() {
        global $wpdb;
        $user_id = get_current_user_id();
        $type = $_POST['type'];
        
        $results = [];

        if ($type == 'inbox') {
            $query = "SELECT * FROM $this->table_name WHERE id IN (
                        SELECT MAX(id) FROM $this->table_name 
                        WHERE recipient_id = %d AND is_archived_recipient = 0 
                        GROUP BY thread_id
                      ) ORDER BY created_at DESC";
            $results = $wpdb->get_results($wpdb->prepare($query, $user_id));
        } 
        elseif ($type == 'sent') {
            $query = "SELECT * FROM $this->table_name WHERE id IN (
                        SELECT MAX(id) FROM $this->table_name 
                        WHERE sender_id = %d 
                        GROUP BY thread_id
                      ) ORDER BY created_at DESC";
            $results = $wpdb->get_results($wpdb->prepare($query, $user_id));
        }
        elseif ($type == 'archive') {
            $query = "SELECT * FROM $this->table_name WHERE id IN (
                        SELECT MAX(id) FROM $this->table_name 
                        WHERE recipient_id = %d AND is_archived_recipient = 1 
                        GROUP BY thread_id
                      ) ORDER BY created_at DESC";
            $results = $wpdb->get_results($wpdb->prepare($query, $user_id));
        }

        $data = [];
        foreach ($results as $r) {
            $sender = get_userdata($r->sender_id);
            $recipient = get_userdata($r->recipient_id);
            $data[] = array(
                'id' => $r->id,
                'thread_id' => $r->thread_id,
                'sender_name' => $sender ? $sender->display_name : 'Unknown',
                'recipient_name' => $recipient ? $recipient->display_name : 'Unknown',
                'subject' => stripslashes($r->subject),
                'date' => date('M j', strtotime($r->created_at)),
                'is_read' => $r->is_read
            );
        }

        wp_send_json_success($data);
    }

    public function ajax_get_thread() {
        global $wpdb;
        $user_id = get_current_user_id();
        $thread_id = sanitize_text_field($_POST['thread_id']);

        $wpdb->query($wpdb->prepare(
            "UPDATE $this->table_name SET is_read = 1 WHERE thread_id = %s AND recipient_id = %d",
            $thread_id, $user_id
        ));

        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $this->table_name WHERE thread_id = %s ORDER BY created_at ASC",
            $thread_id
        ));

        $data = [];
        foreach ($messages as $msg) {
            $sender = get_userdata($msg->sender_id);
            $data[] = array(
                'id' => $msg->id,
                'sender_id' => $msg->sender_id,
                'recipient_id' => $msg->recipient_id,
                'sender_name' => $sender ? $sender->display_name : 'Unknown',
                'message' => wp_kses_post(stripslashes($msg->message)),
                'subject' => stripslashes($msg->subject),
                'thread_id' => $msg->thread_id,
                'date' => date('M j, g:i a', strtotime($msg->created_at))
            );
        }

        wp_send_json_success(array('messages' => $data));
    }

    public function ajax_archive_message() {
        global $wpdb;
        $user_id = get_current_user_id();
        $thread_id = sanitize_text_field($_POST['thread_id']);

        $wpdb->query($wpdb->prepare(
            "UPDATE $this->table_name SET is_archived_recipient = 1 WHERE thread_id = %s AND recipient_id = %d",
            $thread_id, $user_id
        ));

        wp_send_json_success();
    }
}

new WP_Internal_Messenger();