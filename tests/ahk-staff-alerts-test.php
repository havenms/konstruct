<?php
// Standalone synthetic unit tests. No WordPress boot and no network.
define('ABSPATH', __DIR__);
define('AHK_STAFF_ALERT_CONFIG', __DIR__ . '/fixtures/staff-alert-config.php');
$GLOBALS['options'] = array(); $GLOBALS['calls'] = array(); $GLOBALS['scheduled'] = array(); $GLOBALS['fail_bill'] = false;
function add_action($a,$b,$c=10,$d=1) {}
function add_filter($a,$b,$c=10,$d=1) {}
function get_option($k,$d=false) { return isset($GLOBALS['options'][$k])?$GLOBALS['options'][$k]:$d; }
function add_option($k,$v,$deprecated='',$autoload=false) { if (isset($GLOBALS['options'][$k])) return false; $GLOBALS['options'][$k]=$v; return true; }
function update_option($k,$v,$autoload=false) { $GLOBALS['options'][$k]=$v; return true; }
function delete_option($k) { unset($GLOBALS['options'][$k]); return true; }
function wp_next_scheduled($a,$b) { return false; }
function wp_schedule_single_event($a,$b,$c) { $GLOBALS['scheduled'][]=$c; return true; }
function sanitize_textarea_field($v) { return strip_tags($v); }
function ahk_inbox_contact_link($email) { return !empty($GLOBALS['deep_link']) && $email==='fixture@example.invalid' ? 'https://app.gohighlevel.com/v2/location/dxXZxNmnEaDuqgVSIyxr/contacts/detail/SYNTHETICCONTACT00001' : ''; }
function is_email($v) { return filter_var($v,FILTER_VALIDATE_EMAIL); }
function wp_json_encode($v) { return json_encode($v); }
function wp_generate_uuid4() { return '00000000-1111-4222-8333-444444444444'; }
function is_wp_error($r) { return $r instanceof Exception; }
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_remote_post($url,$args) {
    $request=json_decode($args['body'],true); $a=$request['params']['arguments'];
    $GLOBALS['calls'][]=array('url'=>$url,'args'=>$args,'payload'=>$a);
    if ($GLOBALS['fail_bill'] && $a['to']==='+19194149632') return array('response'=>array('code'=>503),'body'=>'temporarily unavailable');
    $answer=array('success'=>true,'accepted'=>true,'messageId'=>'SYNTHETIC_MESSAGE_'.$a['to'],'threadId'=>'SYNTHETIC_THREAD','state'=>'dispatching');
    return array('response'=>array('code'=>200),'body'=>"event: message\ndata: ".json_encode(array('result'=>array('content'=>array(array('type'=>'text','text'=>json_encode($answer))))))."\n\n");
}
require __DIR__ . '/../deploy/ahk-staff-alerts.php';
$count=0;
function check($test,$label) { global $count; if (!$test) { fwrite(STDERR,"FAIL: $label\n"); exit(1); } $count++; }
$data=array('fname'=>'CONTROLLED','lname'=>'UNIT TEST','email'=>'fixture@example.invalid','phone'=>'+12025550123');
$url='https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-1';
$args=array('method'=>'POST','body'=>json_encode(array('formData'=>$data)));
$accepted=array('response'=>array('code'=>200),'body'=>'accepted');
check(ahk_staff_alert_decode('{"error":{"message":"failure"}}')===false,'RPC error is not success');
check(ahk_staff_alert_decode('{"result":{"isError":true}}')===false,'MCP application error is not success');
check(ahk_staff_alert_decode('invalid')===false,'Malformed response is rejected');
check(ahk_staff_alert_observe(false,$args,$url)===false && !$GLOBALS['options'],'No alert before native GHL relay acceptance');
$failure=array('response'=>array('code'=>500),'body'=>'failed');
ahk_staff_alert_observe($failure,$args,$url); check(!$GLOBALS['options'],'Failed GHL relay creates no alert');
ahk_staff_alert_observe($accepted,$args,str_replace('step-1','step-2',$url)); check(!$GLOBALS['options'],'Final property enrichment does not duplicate new-lead alert');
check(ahk_staff_alert_observe($accepted,$args,$url)===$accepted,'Existing relay response preserved');
check(count($GLOBALS['options'])===1,'New accepted inquiry queued exactly once');
$key=array_keys($GLOBALS['options'])[0]; $first=get_option($key);
ahk_staff_alert_observe($accepted,$args,$url); check(count($GLOBALS['options'])===1,'Exact callback replay deduplicates');
check(get_option($key)['event_id']===$first['event_id'],'Retry retains original provider idempotency ID');
check(strpos($first['body'],'not provided yet (contact step only)')!==false,'Partial inquiry does not invent an address');
check(strpos(ahk_staff_alert_body(array_merge($data,array('property_address'=>'QA address')), 'elementor-offer'),'Property address: QA address')!==false,'Supplied address rendered');
$GLOBALS['fail_bill']=true; ahk_staff_alert_dispatch($key);
check(count($GLOBALS['calls'])===2,'One call to each named staff recipient');
check(get_option($key)['done']===false,'Partial failure not marked complete');
check(!empty(get_option($key)['messages']['Tony']) && empty(get_option($key)['messages']['Bill']),'Per-recipient progress retained');
$bill_key=$GLOBALS['calls'][1]['payload']['idempotencyKey'];
$GLOBALS['fail_bill']=false; ahk_staff_alert_dispatch($key);
check(count($GLOBALS['calls'])===3,'Retry sends only failed recipient');
check($GLOBALS['calls'][2]['payload']['idempotencyKey']===$bill_key,'Ambiguous provider retry reuses idempotency key');
check(get_option($key)['done']===true,'Both accepted notifications complete queue entry');
ahk_staff_alert_dispatch($key); check(count($GLOBALS['calls'])===3,'Completed inquiry never resends');
check($GLOBALS['calls'][0]['url']==='https://server.commsync.ai/api/mcp','Only CommSync transport');
check($GLOBALS['calls'][0]['args']['redirection']===0 && $GLOBALS['calls'][0]['args']['sslverify']===true,'No credential forwarding and TLS verified');
check($GLOBALS['calls'][0]['payload']['fromPhoneNumberId']==='SYNTHETIC_LINE','Explicit configured sender');
check(!get_option($key.'_lock'),'Dispatch lock released');
$GLOBALS['deep_link']=true;
$_POST['ahk_submission_uuid']='11111111-2222-4333-8444-555555555555';
ahk_staff_alert_observe($accepted,$args,$url);
$keys=array_values(array_filter(array_keys($GLOBALS['options']),function($k){return preg_match('/^ahk_staff_alert_[a-f0-9]{64}$/D',$k);}));
$second=$keys[1];ahk_staff_alert_dispatch($second);
check(count($GLOBALS['calls'])===5,'New inquiry still sends one alert per recipient');
check(strpos($GLOBALS['calls'][3]['payload']['smsBody'],'/contacts/detail/SYNTHETICCONTACT00001')!==false,'Verified contact deep link included');
check(strpos($GLOBALS['calls'][3]['payload']['smsBody'],'/contacts/smart_list/All')===false,'Generic search link replaced only when resolved');
echo "PASS: $count synthetic staff-alert assertions; no network used.\n";
