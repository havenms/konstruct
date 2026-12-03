<?php
/**
 * Plugin Name: AHK Website Staff Alerts
 * Description: Sends new website-inquiry alerts through CommSync, never directly through a carrier.
 */
if (!defined('ABSPATH')) { exit; }

function ahk_staff_alert_config() {
    $file = defined('AHK_STAFF_ALERT_CONFIG') ? AHK_STAFF_ALERT_CONFIG : '/home/ahkllc/.ahk-commsync.php';
    if (!is_readable($file)) { return array(); }
    $config = require $file;
    return is_array($config) ? $config : array();
}

function ahk_staff_alert_body($data, $route) {
    $name = trim((isset($data['fname']) ? $data['fname'] : '') . ' ' . (isset($data['lname']) ? $data['lname'] : ''));
    $lines = array('Affordable Home King: new website inquiry', 'Name: ' . ($name !== '' ? $name : 'Not provided'));
    foreach (array('phone'=>'Phone', 'email'=>'Email', 'property_address'=>'Property address', 'property_type'=>'Property type', 'property_details'=>'Message') as $field=>$label) {
        if (!empty($data[$field]) && is_scalar($data[$field])) {
            $value = sanitize_textarea_field((string)$data[$field]);
            $lines[] = $label . ': ' . (function_exists('mb_substr') ? mb_substr($value, 0, 500) : substr($value, 0, 500));
        }
    }
    if (empty($data['property_address'])) {
        $lines[] = $route === 'step-1' ? 'Property address: not provided yet (contact step only).' : 'Property address: not provided by this form.';
    }
    $lines[] = 'GHL: https://app.gohighlevel.com/v2/location/dxXZxNmnEaDuqgVSIyxr/contacts/smart_list/All';
    return implode("\n", $lines);
}

function ahk_staff_alert_decode($body) {
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        foreach (preg_split('/\r?\n/', $body) as $line) {
            if (strpos($line, 'data:') === 0) {
                $candidate = json_decode(trim(substr($line, 5)), true);
                if (is_array($candidate) && (isset($candidate['result']) || isset($candidate['error']))) { $decoded = $candidate; }
            }
        }
    }
    if (!is_array($decoded) || isset($decoded['error']) || !empty($decoded['result']['isError'])) { return false; }
    $result = isset($decoded['result']['structuredContent']) ? $decoded['result']['structuredContent'] : null;
    if (!is_array($result)) {
        foreach (isset($decoded['result']['content']) ? $decoded['result']['content'] : array() as $item) {
            if (isset($item['type'], $item['text']) && $item['type'] === 'text') {
                $candidate = json_decode($item['text'], true);
                if (is_array($candidate)) { $result = $candidate; break; }
            }
        }
    }
    return is_array($result) && !empty($result['success']) && !empty($result['messageId']) ? $result : false;
}

function ahk_staff_alert_dispatch($key) {
    if (!preg_match('/^ahk_staff_alert_[a-f0-9]{64}$/D', $key)) { return; }
    $config = ahk_staff_alert_config();
    if (empty($config['token']) || empty($config['phone_number_id'])) { return; }
    $entry = get_option($key, array());
    if (empty($entry['event_id']) || !empty($entry['done'])) { return; }
    $lock_time = get_option($key . '_lock', 0);
    if ($lock_time && (int)$lock_time < time() - 300) { delete_option($key . '_lock'); }
    if (!add_option($key . '_lock', time(), '', false)) { return; }
    try {
        // The inbox bridge resolves only an exact-email contact in the fixed AHK location.
        if (!empty($entry['email']) && function_exists('ahk_inbox_contact_link')) {
            $contact_link = ahk_inbox_contact_link($entry['email']);
            if ($contact_link) {
                $entry['body'] = str_replace('https://app.gohighlevel.com/v2/location/dxXZxNmnEaDuqgVSIyxr/contacts/smart_list/All', $contact_link, $entry['body']);
            }
        }
        foreach (array('Tony'=>'+14125768888', 'Bill'=>'+19194149632') as $recipient=>$number) {
            if (!empty($entry['messages'][$recipient])) { continue; }
            $arguments = array('to'=>$number, 'smsBody'=>$entry['body'], 'fromPhoneNumberId'=>$config['phone_number_id'], 'idempotencyKey'=>'ahk-staff:' . $entry['event_id'] . ':' . strtolower($recipient));
            $response = wp_remote_post('https://server.commsync.ai/api/mcp', array(
                'headers'=>array('Authorization'=>'Bearer ' . $config['token'], 'Content-Type'=>'application/json', 'Accept'=>'application/json, text/event-stream', 'MCP-Protocol-Version'=>'2025-03-26'),
                'body'=>wp_json_encode(array('jsonrpc'=>'2.0', 'id'=>1, 'method'=>'tools/call', 'params'=>array('name'=>'compose_sms', 'arguments'=>$arguments))),
                'timeout'=>20, 'redirection'=>0, 'sslverify'=>true, 'user-agent'=>'AHK-Staff-Alerts/1.0',
            ));
            $result = !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 ? ahk_staff_alert_decode(wp_remote_retrieve_body($response)) : false;
            if ($result) {
                $entry['messages'][$recipient] = array('message_id'=>$result['messageId'], 'thread_id'=>isset($result['threadId'])?$result['threadId']:null, 'state'=>isset($result['state'])?$result['state']:'accepted');
                update_option($key, $entry, false);
            }
        }
        $entry['attempts'] = (isset($entry['attempts']) ? $entry['attempts'] : 0) + 1;
        $entry['done'] = !empty($entry['messages']['Tony']) && !empty($entry['messages']['Bill']);
        update_option($key, $entry, false);
        if (!$entry['done'] && $entry['attempts'] < 8 && !wp_next_scheduled('ahk_staff_alert_dispatch', array($key))) {
            wp_schedule_single_event(time() + min(3600, 60 * pow(2, $entry['attempts'])), 'ahk_staff_alert_dispatch', array($key));
        }
    } finally { delete_option($key . '_lock'); }
}
add_action('ahk_staff_alert_dispatch', 'ahk_staff_alert_dispatch');

function ahk_staff_alert_observe($preempt, $args, $url) {
    $routes = array('https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-1'=>'step-1', 'https://affordablehomeking.com/wp-json/ahk-ghl/v1/elementor-contact'=>'elementor-contact', 'https://affordablehomeking.com/wp-json/ahk-ghl/v1/elementor-offer'=>'elementor-offer');
    if (!isset($routes[$url]) || is_wp_error($preempt) || !is_array($preempt) || wp_remote_retrieve_response_code($preempt) < 200 || wp_remote_retrieve_response_code($preempt) >= 300 || strtoupper(isset($args['method'])?$args['method']:'') !== 'POST') { return $preempt; }
    $config = ahk_staff_alert_config();
    if (empty($config['token']) || empty($config['phone_number_id'])) { return $preempt; }
    $body = isset($args['body']) && is_string($args['body']) ? json_decode($args['body'], true) : null;
    $data = is_array($body) && isset($body['formData']) ? $body['formData'] : null;
    if (!is_array($data) || empty($data['email']) || !is_email($data['email'])) { return $preempt; }
    $request = json_decode(file_get_contents('php://input'), true);
    $uuid = isset($_POST['ahk_submission_uuid']) ? (string)$_POST['ahk_submission_uuid'] : (isset($request['submission_uuid']) ? (string)$request['submission_uuid'] : '');
    ksort($data);
    $identity = preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $uuid) ? $uuid . ':' . strtolower($data['email']) : $routes[$url] . ':' . wp_json_encode($data);
    $key = 'ahk_staff_alert_' . hash('sha256', $identity);
    $entry = array('event_id'=>wp_generate_uuid4(), 'email'=>strtolower($data['email']), 'created_at'=>gmdate('c'), 'body'=>ahk_staff_alert_body($data, $routes[$url]), 'messages'=>array(), 'attempts'=>0, 'done'=>false);
    if (add_option($key, $entry, '', false)) {
        wp_schedule_single_event(time()+60, 'ahk_staff_alert_dispatch', array($key));
        add_action('shutdown', function() use ($key) { ahk_staff_alert_dispatch($key); });
    }
    return $preempt;
}
add_filter('pre_http_request', 'ahk_staff_alert_observe', 30, 3);

add_action('wp_enqueue_scripts', function() {
    // This host returns 404 for MU-plugin asset URLs; use native inline enqueue.
    wp_register_script('ahk-staff-alert-id', false, array('jquery'), '20261202', true);
    wp_enqueue_script('ahk-staff-alert-id');
    wp_add_inline_script('ahk-staff-alert-id', file_get_contents(__DIR__ . '/ahk-staff-alert-id.js'), 'after');
});
