<?php
/**
 * Plugin Name: AHK Website Conversations
 * Description: Records accepted website inquiries as inbound GHL WebChat messages. Never sends email or SMS.
 */
if (!defined('ABSPATH')) { exit; }

function ahk_inbox_config() {
    $file = defined('AHK_INBOX_CONFIG') ? AHK_INBOX_CONFIG : '/home/ahkllc/.ahk-ghl-inbox.php';
    $config = is_readable($file) ? require $file : array();
    return is_array($config) && !empty($config['token']) && isset($config['location_id']) && $config['location_id'] === 'dxXZxNmnEaDuqgVSIyxr' ? $config : array();
}

function ahk_inbox_api($method, $path, $data = null) {
    $config = ahk_inbox_config();
    if (!$config) { return array('code'=>0, 'data'=>array()); }
    $args = array('method'=>$method, 'headers'=>array('Authorization'=>'Bearer ' . $config['token'], 'Version'=>'2021-07-28', 'Accept'=>'application/json', 'Content-Type'=>'application/json'), 'timeout'=>15, 'redirection'=>0, 'sslverify'=>true, 'user-agent'=>'AHK-Website-Inbox/1.0');
    if ($data !== null) { $args['body'] = wp_json_encode($data); }
    $response = wp_remote_request('https://services.leadconnectorhq.com' . $path, $args);
    if (is_wp_error($response)) { return array('code'=>0, 'data'=>array()); }
    $decoded = json_decode(wp_remote_retrieve_body($response), true);
    return array('code'=>wp_remote_retrieve_response_code($response), 'data'=>is_array($decoded)?$decoded:array());
}

function ahk_inbox_body($data, $route, $reference) {
    $labels = array('step-1'=>'Homepage contact capture', 'step-2'=>'Homepage property details', 'elementor-contact'=>'Elementor contact message', 'elementor-offer'=>'Elementor property inquiry');
    $lines = array('Website inquiry: ' . $labels[$route]);
    foreach (array('fname'=>'First name','lname'=>'Last name','email'=>'Email','phone'=>'Phone','property_address'=>'Property address','property_type'=>'Property type','selling_timeline'=>'Selling timeline','property_details'=>'Message') as $field=>$label) {
        if (isset($data[$field]) && is_scalar($data[$field]) && (string)$data[$field] !== '') {
            $value = sanitize_textarea_field((string)$data[$field]);
            $lines[] = $label . ': ' . (function_exists('mb_substr')?mb_substr($value,0,2000):substr($value,0,2000));
        }
    }
    $lines[] = '[AHK website inquiry ' . $reference . ']';
    return implode("\n", $lines);
}

function ahk_inbox_contact_link($email) {
    $email = strtolower((string)$email);
    $id = isset($GLOBALS['ahk_inbox_contacts'][$email]) ? $GLOBALS['ahk_inbox_contacts'][$email] : '';
    return preg_match('/^[A-Za-z0-9]{10,64}$/D', $id) ? 'https://app.gohighlevel.com/v2/location/dxXZxNmnEaDuqgVSIyxr/contacts/detail/' . $id : '';
}

function ahk_inbox_retry($key, $entry, $error) {
    $entry['error'] = $error;
    $entry['attempts'] = (isset($entry['attempts'])?(int)$entry['attempts']:0) + 1;
    $entry['blocked'] = (bool)preg_match('/_http_(400|401|403|422)$/D',$error) || in_array($error,array('ambiguous_contact','ambiguous_conversation'),true);
    update_option($key, $entry, false);
    if (!$entry['blocked'] && $entry['attempts'] < 8 && !wp_next_scheduled('ahk_inbox_dispatch', array($key))) {
        wp_schedule_single_event(time()+min(3600,30*pow(2,$entry['attempts'])), 'ahk_inbox_dispatch', array($key));
    }
}

function ahk_inbox_verify_message($id, $contact_id, $reference) {
    $r = ahk_inbox_api('GET', '/conversations/messages/' . rawurlencode($id));
    $m = isset($r['data']['message']) && is_array($r['data']['message']) ? $r['data']['message'] : array();
    return $r['code']===200 && isset($m['contactId'],$m['locationId'],$m['direction'],$m['body']) && $m['contactId']===$contact_id && $m['locationId']==='dxXZxNmnEaDuqgVSIyxr' && $m['direction']==='inbound' && is_string($m['body']) && strpos($m['body'],'[AHK website inquiry ' . $reference . ']')!==false;
}

function ahk_inbox_dispatch($key) {
    if (!preg_match('/^ahk_inbox_[a-f0-9]{64}$/D',$key)) { return; }
    $entry = get_option($key,array());
    if (empty($entry['email']) || !empty($entry['done']) || !empty($entry['blocked']) || !ahk_inbox_config()) { return; }
    $lock = get_option($key.'_lock',0);
    if ($lock && (int)$lock < time()-300) { delete_option($key.'_lock'); }
    if (!add_option($key.'_lock',time(),'',false)) { return; }
    try {
        $search = ahk_inbox_api('GET','/contacts/?' . http_build_query(array('locationId'=>'dxXZxNmnEaDuqgVSIyxr','query'=>$entry['email'],'limit'=>100)));
        if ($search['code']!==200) { ahk_inbox_retry($key,$entry,'contact_search_http_'.$search['code']); return; }
        $contacts = isset($search['data']['contacts']) && is_array($search['data']['contacts']) ? $search['data']['contacts'] : array();
        $matches = array_values(array_filter($contacts,function($c) use($entry) { return isset($c['id'],$c['email'],$c['locationId']) && strtolower($c['email'])===$entry['email'] && $c['locationId']==='dxXZxNmnEaDuqgVSIyxr' && preg_match('/^[A-Za-z0-9]{10,64}$/D',$c['id']); }));
        // This API emits nextPageUrl even for a complete one-row result. Use actual counts/nextPage.
        $meta = isset($search['data']['meta']) && is_array($search['data']['meta']) ? $search['data']['meta'] : array();
        $has_more = !empty($meta['nextPage']) || (isset($meta['total']) && is_numeric($meta['total']) ? (int)$meta['total'] > count($contacts) : count($contacts)>=100);
        if (count($matches)!==1 || $has_more) { ahk_inbox_retry($key,$entry,count($matches)===0?'contact_not_ready':'ambiguous_contact'); return; }
        $contact_id = $matches[0]['id'];
        $entry['contact_id'] = $contact_id;
        $GLOBALS['ahk_inbox_contacts'][$entry['email']] = $contact_id;
        if (empty($entry['message_id'])) {
            $found = ahk_inbox_api('GET','/conversations/search?' . http_build_query(array('locationId'=>'dxXZxNmnEaDuqgVSIyxr','contactId'=>$contact_id)));
            if ($found['code']!==200 || !isset($found['data']['conversations']) || !is_array($found['data']['conversations'])) { ahk_inbox_retry($key,$entry,'conversation_search_http_'.$found['code']); return; }
            $conversations = array_values(array_filter($found['data']['conversations'],function($c) use($contact_id) { return isset($c['id'],$c['contactId']) && $c['contactId']===$contact_id; }));
            if (count($conversations)>1) { ahk_inbox_retry($key,$entry,'ambiguous_conversation'); return; }
            if ($conversations) {
                $entry['conversation_id'] = $conversations[0]['id'];
                $existing = ahk_inbox_api('GET','/conversations/' . rawurlencode($entry['conversation_id']) . '/messages?limit=100');
                if ($existing['code']!==200 || !isset($existing['data']['messages']['messages']) || !is_array($existing['data']['messages']['messages'])) { ahk_inbox_retry($key,$entry,'message_search_http_'.$existing['code']); return; }
                foreach ($existing['data']['messages']['messages'] as $message) {
                    if (isset($message['id'],$message['body']) && is_string($message['body']) && strpos($message['body'],'[AHK website inquiry ' . $entry['reference'] . ']')!==false) { $entry['message_id']=$message['id']; break; }
                }
            }
            if (empty($entry['message_id'])) {
                // A timeout/5xx can have committed remotely. Reconcile, but never blindly resend it.
                if (!empty($entry['uncertain'])) { ahk_inbox_retry($key,$entry,'uncertain_delivery_reconcile_only'); return; }
                $payload = array('type'=>'WebChat','contactId'=>$contact_id,'direction'=>'inbound','message'=>$entry['body'],'date'=>$entry['created_at']);
                if (!empty($entry['conversation_id'])) { $payload['conversationId']=$entry['conversation_id']; }
                $sent = ahk_inbox_api('POST','/conversations/messages/inbound',$payload);
                if ($sent['code']<200 || $sent['code']>=300 || empty($sent['data']['success']) || empty($sent['data']['messageId'])) {
                    $entry['uncertain'] = $sent['code']===0 || $sent['code']>=500 || ($sent['code']>=200 && $sent['code']<300);
                    ahk_inbox_retry($key,$entry,'message_post_http_'.$sent['code']); return;
                }
                $entry['message_id']=$sent['data']['messageId'];
                $entry['conversation_id']=isset($sent['data']['conversationId'])?$sent['data']['conversationId']:null;
            }
            // Save the remote ID before verifying, so a read failure cannot send a second message.
            update_option($key,$entry,false);
        }
        if (!ahk_inbox_verify_message($entry['message_id'],$contact_id,$entry['reference'])) { ahk_inbox_retry($key,$entry,'message_verification_pending'); return; }
        $entry['done']=true; $entry['error']=null;
        update_option($key,$entry,false);
    } catch (Throwable $e) {
        ahk_inbox_retry($key,$entry,'runtime_error');
    } finally { delete_option($key.'_lock'); }
}
add_action('ahk_inbox_dispatch','ahk_inbox_dispatch');

function ahk_inbox_observe($preempt,$args,$url) {
    $routes = array('https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-1'=>'step-1','https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-2'=>'step-2','https://affordablehomeking.com/wp-json/ahk-ghl/v1/elementor-contact'=>'elementor-contact','https://affordablehomeking.com/wp-json/ahk-ghl/v1/elementor-offer'=>'elementor-offer');
    if (!isset($routes[$url]) || !is_array($preempt) || is_wp_error($preempt) || wp_remote_retrieve_response_code($preempt)<200 || wp_remote_retrieve_response_code($preempt)>=300 || strtoupper(isset($args['method'])?$args['method']:'')!=='POST' || !ahk_inbox_config()) { return $preempt; }
    $body = isset($args['body']) && is_string($args['body'])?json_decode($args['body'],true):null;
    $data = is_array($body) && isset($body['formData'])?$body['formData']:null;
    if (!is_array($data) || empty($data['email']) || !is_string($data['email']) || !is_email($data['email'])) { return $preempt; }
    $request = json_decode(file_get_contents('php://input'),true);
    $uuid = isset($_POST['ahk_submission_uuid'])?(string)$_POST['ahk_submission_uuid']:(isset($request['submission_uuid'])?(string)$request['submission_uuid']:'');
    ksort($data);
    $identity = $routes[$url] . ':' . (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$uuid)?$uuid.':'.strtolower($data['email']):wp_json_encode($data));
    $reference = hash('sha256',$identity);
    $key = 'ahk_inbox_'.$reference;
    $entry = array('email'=>strtolower($data['email']),'reference'=>$reference,'route'=>$routes[$url],'created_at'=>gmdate('c'),'body'=>ahk_inbox_body($data,$routes[$url],$reference),'done'=>false,'attempts'=>0);
    if (add_option($key,$entry,'',false)) {
        $recent = get_option('ahk_inbox_recent',array());
        $recent[]=$key; update_option('ahk_inbox_recent',array_slice(array_unique($recent),-100),false);
        wp_schedule_single_event(time()+60,'ahk_inbox_dispatch',array($key));
        add_action('shutdown',function() use($key) { ahk_inbox_dispatch($key); });
    }
    return $preempt;
}
// The native relay runs at 20. Resolve the contact before the staff-alert shutdown callback at 30.
add_filter('pre_http_request','ahk_inbox_observe',25,3);

add_action('admin_menu',function() {
    add_management_page('AHK website inbox','AHK website inbox','manage_options','ahk-website-inbox',function() {
        if (!current_user_can('manage_options')) { return; }
        echo '<div class="wrap"><h1>AHK website inbox</h1><p>Recent website-inquiry logging. No outbound email or SMS is sent by this module. An uncertain delivery is reconciled without blind resend.</p><pre>';
        foreach (array_reverse(get_option('ahk_inbox_recent',array())) as $key) {
            $e=get_option($key,array());
            $safe=array_intersect_key($e,array_flip(array('reference','route','created_at','done','attempts','contact_id','conversation_id','message_id','error','uncertain')));
            echo esc_html(wp_json_encode($safe)) . "\n";
        }
        echo '</pre></div>';
    });
});
