<?php
// Synthetic acceptance of queue behavior; run with networking disabled.
define('ABSPATH',__DIR__);
define('AHK_INBOX_CONFIG',__DIR__.'/fixtures/inbox-config.php');
$GLOBALS['options']=array();$GLOBALS['calls']=array();$GLOBALS['scheduled']=array();$GLOBALS['remote']=array();$GLOBALS['mode']='ok';
function add_action($a,$b,$c=10,$d=1) {}
function add_filter($a,$b,$c=10,$d=1) {}
function get_option($k,$d=false) { return isset($GLOBALS['options'][$k])?$GLOBALS['options'][$k]:$d; }
function add_option($k,$v,$x='',$autoload=false) { if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true; }
function update_option($k,$v,$autoload=false) { $GLOBALS['options'][$k]=$v;return true; }
function delete_option($k) { unset($GLOBALS['options'][$k]);return true; }
function wp_next_scheduled($a,$b) { return false; }
function wp_schedule_single_event($a,$b,$c) { $GLOBALS['scheduled'][]=$c;return true; }
function sanitize_textarea_field($v) { return strip_tags($v); }
function is_email($v) { return filter_var($v,FILTER_VALIDATE_EMAIL); }
function wp_json_encode($v) { return json_encode($v); }
function is_wp_error($v) { return $v instanceof Exception; }
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function answer($code,$data) { return array('response'=>array('code'=>$code),'body'=>json_encode($data)); }
function wp_remote_request($url,$args) {
    $GLOBALS['calls'][]=array('url'=>$url,'args'=>$args);
    $path=parse_url($url,PHP_URL_PATH);$mode=$GLOBALS['mode'];
    $cid='SYNTHETICCONTACT00001';$loc='dxXZxNmnEaDuqgVSIyxr';
    if($path==='/contacts/') {
        if($mode==='auth_denied')return answer(403,array());
        $contacts=$mode==='missing_contact'?array():array(array('id'=>$cid,'email'=>'fixture@example.invalid','locationId'=>$mode==='wrong_location'?'OTHER_LOCATION':$loc));
        if($mode==='duplicate_contact')$contacts[]=array('id'=>'SYNTHETICCONTACT00002','email'=>'fixture@example.invalid','locationId'=>$loc);
        return answer(200,array('contacts'=>$contacts,'meta'=>array('total'=>count($contacts),'nextPageUrl'=>'https://example.invalid/generated-cursor-even-when-complete','nextPage'=>'')));
    }
    if($path==='/conversations/search')return answer(200,array('conversations'=>$mode==='no_conversation'?array():array(array('id'=>'SYNTHETICCONVO000001','contactId'=>$cid))));
    if($path==='/conversations/SYNTHETICCONVO000001/messages')return answer(200,array('messages'=>array('messages'=>array_values($GLOBALS['remote']))));
    if($path==='/conversations/messages/inbound' && $args['method']==='POST') {
        $d=json_decode($args['body'],true);$id='SYNTHETICMESSAGE00001';
        if($mode!=='timeout_no_commit')$GLOBALS['remote'][$id]=array('id'=>$id,'body'=>$d['message'],'contactId'=>$cid,'locationId'=>$loc,'direction'=>$d['direction']);
        if($mode==='timeout_commit'||$mode==='timeout_no_commit')return new Exception('SYNTHETIC ambiguous network timeout');
        return answer(201,array('success'=>true,'messageId'=>$id,'conversationId'=>'SYNTHETICCONVO000001'));
    }
    if(strpos($path,'/conversations/messages/')===0) {
        if($mode==='verify_failure')return answer(503,array());
        $id=basename($path);return answer(200,array('message'=>isset($GLOBALS['remote'][$id])?$GLOBALS['remote'][$id]:array()));
    }
    throw new Exception('Unexpected synthetic API path');
}
require __DIR__.'/../deploy/ahk-ghl-inbox.php';
$count=0;
function check($value,$label) { global $count;if(!$value){fwrite(STDERR,"FAIL: $label\n");exit(1);}$count++; }
function reset_fixture() { $GLOBALS['options']=array();$GLOBALS['calls']=array();$GLOBALS['remote']=array();$GLOBALS['scheduled']=array();$GLOBALS['mode']='ok';$GLOBALS['ahk_inbox_contacts']=array();$_POST=array('ahk_submission_uuid'=>'00000000-1111-4222-8333-444444444444'); }
function entry_keys() { return array_values(array_filter(array_keys($GLOBALS['options']),function($k){return preg_match('/^ahk_inbox_[a-f0-9]{64}$/D',$k);})); }
function post_count() { return count(array_filter($GLOBALS['calls'],function($c){return $c['args']['method']==='POST';})); }
$data=array('fname'=>'CONTROLLED','lname'=>'UNIT TEST','email'=>'fixture@example.invalid','property_details'=>'<script>QA</script> Synthetic test only.');
$args=array('method'=>'POST','body'=>json_encode(array('formData'=>$data)));
$url='https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-1';
$accepted=answer(200,array('success'=>true));
reset_fixture();
check(ahk_inbox_observe(false,$args,$url)===false && !entry_keys(),'Native GHL delivery must be accepted first');
ahk_inbox_observe(answer(500,array()),$args,$url);check(!entry_keys(),'Native forwarding failure creates no conversation work');
ahk_inbox_observe($accepted,$args,'https://unrelated.example.invalid/');check(!entry_keys(),'Other destinations are ignored');
check(ahk_inbox_observe($accepted,$args,$url)===$accepted,'Native response preserved');
check(count(entry_keys())===1,'One accepted inquiry queued');$key=entry_keys()[0];$entry=get_option($key);
check(strpos($entry['body'],'<script>')===false,'Message text is sanitized');
check(strpos($entry['body'],'[AHK website inquiry '.$entry['reference'].']')!==false,'Stable reconciliation marker included');
ahk_inbox_observe($accepted,$args,$url);check(count(entry_keys())===1,'Exact observed request retry deduplicates');
ahk_inbox_observe($accepted,$args,str_replace('step-1','step-2',$url));check(count(entry_keys())===2,'Property enrichment is a separate message, not a separate contact');
ahk_inbox_dispatch($key);$done=get_option($key);
check(!empty($done['done']) && !empty($done['message_id']),'Remote message independently verified before done');
check(post_count()===1,'One inbound creation call');
$posts=array_values(array_filter($GLOBALS['calls'],function($c){return $c['args']['method']==='POST';}));$payload=json_decode($posts[0]['args']['body'],true);
check($payload['type']==='WebChat' && $payload['direction']==='inbound','Never represents the website request as outbound SMS');
check($payload['contactId']==='SYNTHETICCONTACT00001','Uses exact matched existing contact');
check(strpos(ahk_inbox_contact_link('fixture@example.invalid'),'/contacts/detail/SYNTHETICCONTACT00001')!==false,'Direct contact link uses verified lookup');
ahk_inbox_dispatch($key);check(post_count()===1,'Completed event never resends');
check(!get_option($key.'_lock'),'Lock released');
foreach($GLOBALS['calls'] as $call){check(strpos($call['url'],'https://services.leadconnectorhq.com/')===0,'Fixed API origin');check($call['args']['redirection']===0 && $call['args']['sslverify']===true,'No redirected bearer or unverified TLS');}
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='missing_contact';ahk_inbox_dispatch($key);check(post_count()===0 && get_option($key)['error']==='contact_not_ready','Waits for asynchronous native Contact creation');
$GLOBALS['mode']='ok';ahk_inbox_dispatch($key);check(get_option($key)['done']===true,'Deferred lookup recovers normally');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='wrong_location';ahk_inbox_dispatch($key);check(post_count()===0,'Cross-location contact never used');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='duplicate_contact';ahk_inbox_dispatch($key);check(post_count()===0 && get_option($key)['blocked'],'Ambiguous exact contacts stop without writing');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='verify_failure';ahk_inbox_dispatch($key);check(post_count()===1 && !get_option($key)['done'] && !empty(get_option($key)['message_id']),'Read failure preserves created message ID');$GLOBALS['mode']='ok';ahk_inbox_dispatch($key);check(post_count()===1 && get_option($key)['done'],'Verification retry does not create again');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='timeout_commit';ahk_inbox_dispatch($key);check(!empty(get_option($key)['uncertain']) && post_count()===1,'Ambiguous post is recorded');$GLOBALS['mode']='ok';ahk_inbox_dispatch($key);check(post_count()===1 && get_option($key)['done'],'Committed timeout reconciles by stable marker');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='timeout_no_commit';ahk_inbox_dispatch($key);$GLOBALS['mode']='ok';ahk_inbox_dispatch($key);check(post_count()===1 && !get_option($key)['done'],'Unknown delivery is held rather than blindly resent');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='no_conversation';ahk_inbox_dispatch($key);check(post_count()===1 && get_option($key)['done'],'Contact-only inbound API can create first conversation');$posts=array_values(array_filter($GLOBALS['calls'],function($c){return $c['args']['method']==='POST';}));check(!isset(json_decode($posts[0]['args']['body'],true)['conversationId']),'No invented conversation ID supplied');
reset_fixture();ahk_inbox_observe($accepted,$args,$url);$key=entry_keys()[0];$GLOBALS['mode']='auth_denied';ahk_inbox_dispatch($key);$call_count=count($GLOBALS['calls']);ahk_inbox_dispatch($key);check(get_option($key)['blocked'] && count($GLOBALS['calls'])===$call_count,'Authorization denial stops, without alternate credentials or repeated requests');
echo "PASS: $count synthetic inbox assertions; no network used.\n";
