<?php
// Synthetic field-sync tests. No WordPress bootstrap, credentials or network.
define('ABSPATH',__DIR__);
$GLOBALS['options']=array();$GLOBALS['api_calls']=array();$GLOBALS['mode']='ok';$GLOBALS['scheduled']=array();
function add_action(...$a){} function add_filter(...$a){}
function get_option($k,$d=false){return isset($GLOBALS['options'][$k])?$GLOBALS['options'][$k]:$d;}
function add_option($k,$v,$x='',$a=false){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function update_option($k,$v,$a=false){$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);return true;}
function wp_next_scheduled(...$a){return false;} function wp_schedule_single_event($t,$h,$a){$GLOBALS['scheduled'][]=$a;return true;}
function is_wp_error($v){return $v instanceof Exception;} function wp_remote_retrieve_response_code($r){return $r['response']['code'];}
function wp_json_encode($v){return json_encode($v);} function sanitize_textarea_field($v){return strip_tags($v);} function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function ahk_inbox_config(){return array('token'=>'SYNTHETIC_NONFUNCTIONAL_TOKEN','location_id'=>'dxXZxNmnEaDuqgVSIyxr');}
function ahk_inbox_api($method,$path,$data=null){
 $GLOBALS['api_calls'][]=array('method'=>$method,'path'=>$path,'data'=>$data);$mode=$GLOBALS['mode'];
 if($mode==='auth_denied')return array('code'=>403,'data'=>array());
 if(strpos($path,'/contacts/?')===0){$rows=$mode==='missing_contact'?array():array($GLOBALS['fixture_contact']);if($mode==='duplicate_contact')$rows[]=$GLOBALS['fixture_contact'];return array('code'=>200,'data'=>array('contacts'=>$rows,'meta'=>array('total'=>count($rows),'nextPage'=>'','nextPageUrl'=>'https://example.invalid/generated-but-complete')));}
 if(strpos($path,'/contacts/')===0){
  if($method==='PUT')foreach($data['customFields'] as $f){$GLOBALS['fixture_contact']['customFields']=array_values(array_filter($GLOBALS['fixture_contact']['customFields'],function($v)use($f){return $v['id']!==$f['id'];}));$GLOBALS['fixture_contact']['customFields'][]=array('id'=>$f['id'],'value'=>$f['field_value']);}
  return array('code'=>200,'data'=>array('contact'=>$GLOBALS['fixture_contact']));
 }
 if(strpos($path,'/opportunities/search?')===0){$rows=$mode==='missing_opportunity'?array():array($GLOBALS['fixture_opportunity']);if($mode==='duplicate_opportunity')$rows[]=$GLOBALS['fixture_opportunity'];return array('code'=>200,'data'=>array('opportunities'=>$rows,'meta'=>array('total'=>count($rows),'nextPage'=>'')));}
 if(strpos($path,'/opportunities/')===0){
  if($method==='PUT'){
   foreach($data['customFields'] as $f){$GLOBALS['fixture_opportunity']['customFields']=array_values(array_filter($GLOBALS['fixture_opportunity']['customFields'],function($v)use($f){return $v['id']!==$f['id'];}));$GLOBALS['fixture_opportunity']['customFields'][]=array('id'=>$f['id'],'fieldValue'=>$f['field_value']);}
   if($mode==='committed_timeout')return array('code'=>0,'data'=>array());
  }
  return array('code'=>200,'data'=>array('opportunity'=>$GLOBALS['fixture_opportunity']));
 }
 throw new Exception('Unexpected API path');
}
require __DIR__.'/../deploy/ahk-ghl-field-sync.php';
function reset_case(){
 $GLOBALS['options']=array();$GLOBALS['api_calls']=array();$GLOBALS['scheduled']=array();$GLOBALS['mode']='ok';$_POST=array('ahk_submission_uuid'=>'11111111-2222-4333-8444-555555555555');
 $GLOBALS['fixture_contact']=array('id'=>'SYNTHETICCONTACT00001','locationId'=>'dxXZxNmnEaDuqgVSIyxr','email'=>'fixture@example.invalid','address1'=>'CONTROLLED QA ADDRESS','source'=>'EXISTING BUILT-IN CONTACT SOURCE','customFields'=>array(array('id'=>'0FdwopFLT06FB6d9Z3Gg','value'=>'CONTROLLED QA ADDRESS'),array('id'=>'UNRELATED_CONTACT_FIELD','value'=>'KEEP CONTACT')));
 $GLOBALS['fixture_opportunity']=array('id'=>'SYNTHETICOPPORT000001','contactId'=>'SYNTHETICCONTACT00001','locationId'=>'dxXZxNmnEaDuqgVSIyxr','pipelineId'=>'c6FgdC0G0ltPsNxd42aQ','pipelineStageId'=>'EXISTING_STAGE','status'=>'open','assignedTo'=>'EXISTING_OWNER','name'=>'EXISTING OPPORTUNITY','source'=>'EXISTING BUILT-IN OPPORTUNITY SOURCE','monetaryValue'=>25,'customFields'=>array(array('id'=>'UNRELATED_OPPORTUNITY_FIELD','fieldValue'=>'KEEP OPPORTUNITY')));
}
function key_for($data=array(),$route='step-1'){$d=array_merge(array('email'=>'fixture@example.invalid'),$data);$url='https://affordablehomeking.com/wp-json/ahk-ghl/v1/'.$route;$r=ahk_fields_observe(array('response'=>array('code'=>200)),array('method'=>'POST','body'=>json_encode(array('formData'=>$d))),$url);$keys=array_values(array_filter(array_keys($GLOBALS['options']),function($k){return preg_match('/^ahk_field_sync_[a-f0-9]{64}$/D',$k);}));return end($keys);}
function writes(){return array_values(array_filter($GLOBALS['api_calls'],function($c){return $c['method']!=='GET';}));}
$checks=0;function check($ok,$label){global $checks;if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}$checks++;}
reset_case();$before=ahk_fields_core($GLOBALS['fixture_opportunity']);$key=key_for();ahk_fields_dispatch($key);
check(get_option($key)['done']===true,'Successful sync is independently verified');
check(ahk_fields_value($GLOBALS['fixture_contact'],'NfXz1FqiJhcgVYdYyEpQ')==='Website','Blank Contact Lead Source filled with actual Website option');
check(ahk_fields_value($GLOBALS['fixture_opportunity'],'tBXCHjAlRtpftovWm3rj')==='Website','Blank Opportunity Lead Source filled');
check(ahk_fields_value($GLOBALS['fixture_opportunity'],'I8N8WxWcsnVapNhHv0O3')==='CONTROLLED QA ADDRESS','Address copied into separate Opportunity field');
check(ahk_fields_core($GLOBALS['fixture_opportunity'])===$before,'ID, pipeline, stage, owner, name, built-in source and value preserved');
check($GLOBALS['fixture_contact']['source']==='EXISTING BUILT-IN CONTACT SOURCE','Built-in Contact source untouched');
check(ahk_fields_value($GLOBALS['fixture_contact'],'UNRELATED_CONTACT_FIELD')==='KEEP CONTACT' && ahk_fields_value($GLOBALS['fixture_opportunity'],'UNRELATED_OPPORTUNITY_FIELD')==='KEEP OPPORTUNITY','Unrelated custom fields preserved');
check(count(writes())===2,'Only two field updates; no entity creation');
foreach(writes() as $w){check($w['method']==='PUT' && array_keys($w['data'])===array('customFields'),'Only customFields PUT payloads');}
$write_count=count(writes());ahk_fields_dispatch($key);check(count(writes())===$write_count,'Completed dispatch never repeats writes');
key_for();check(count(get_option('ahk_fields_recent'))===1,'Exact incoming retry has one event');
check(!get_option($key.'_lock') && !get_option('ahk_fields_contact_lock_'.hash('sha256','SYNTHETICCONTACT00001')),'Both dispatch locks released');
reset_case();$GLOBALS['fixture_contact']['customFields'][]=array('id'=>'NfXz1FqiJhcgVYdYyEpQ','value'=>'Google');$GLOBALS['fixture_opportunity']['customFields'][]=array('id'=>'tBXCHjAlRtpftovWm3rj','fieldValue'=>'Referral');$GLOBALS['fixture_opportunity']['customFields'][]=array('id'=>'I8N8WxWcsnVapNhHv0O3','fieldValue'=>'MANUAL EXISTING ADDRESS');$key=key_for();ahk_fields_dispatch($key);
check(!writes(),'Existing source attribution and address are not overwritten by contact-only capture');
check(get_option($key)['done'],'Verified no-op completes');
reset_case();$GLOBALS['fixture_contact']['customFields'][]=array('id'=>'NfXz1FqiJhcgVYdYyEpQ','value'=>'Google');$key=key_for();ahk_fields_dispatch($key);check(ahk_fields_value($GLOBALS['fixture_opportunity'],'tBXCHjAlRtpftovWm3rj')==='Google','Existing Contact attribution propagated when Opportunity source is blank');
reset_case();$GLOBALS['fixture_opportunity']['customFields'][]=array('id'=>'I8N8WxWcsnVapNhHv0O3','fieldValue'=>'OLD ADDRESS');$key=key_for(array('property_address'=>'CONTROLLED QA ADDRESS'),'step-2');ahk_fields_dispatch($key);check(ahk_fields_value($GLOBALS['fixture_opportunity'],'I8N8WxWcsnVapNhHv0O3')==='CONTROLLED QA ADDRESS','Actual step-two address enrichment updates the existing Opportunity');
reset_case();$key=key_for(array('property_address'=>'NEW ADDRESS'),'step-2');ahk_fields_dispatch($key);check(!get_option($key)['done'] && get_option($key)['error']==='contact_address_not_current_for_submission','Waits for native Contact persistence instead of sending stale address');$GLOBALS['fixture_contact']['customFields'][0]['value']='NEW ADDRESS';$GLOBALS['fixture_contact']['address1']='NEW ADDRESS';ahk_fields_dispatch($key);check(get_option($key)['done'] && ahk_fields_value($GLOBALS['fixture_opportunity'],'I8N8WxWcsnVapNhHv0O3')==='NEW ADDRESS','Deferred address catches up safely');
reset_case();$GLOBALS['fixture_contact']['customFields']=array();$GLOBALS['fixture_contact']['address1']='';$key=key_for();ahk_fields_dispatch($key);check(get_option($key)['done'] && !get_option($key)['property_address_present'],'Missing uncaptured address is not fabricated');
reset_case();$key=key_for();$GLOBALS['mode']='missing_opportunity';ahk_fields_dispatch($key);check(!get_option($key)['done'] && get_option($key)['error']==='open_opportunity_not_ready','Asynchronous native Opportunity creation is awaited');check(count(array_filter(writes(),function($w){return strpos($w['path'],'/opportunities/')===0;}))===0,'No replacement Opportunity created');$GLOBALS['mode']='ok';ahk_fields_dispatch($key);check(get_option($key)['done'],'Existing native Opportunity resolves on retry');
reset_case();$key=key_for();$GLOBALS['mode']='duplicate_opportunity';ahk_fields_dispatch($key);check(get_option($key)['blocked'] && get_option($key)['error']==='ambiguous_open_opportunity','Multiple open Opportunities fail closed');
reset_case();$key=key_for();$GLOBALS['fixture_opportunity']['status']='won';ahk_fields_dispatch($key);check(count(array_filter(writes(),function($w){return strpos($w['path'],'/opportunities/')===0;}))===0,'Closed Opportunity is never rewritten');
reset_case();$key=key_for();$GLOBALS['mode']='committed_timeout';ahk_fields_dispatch($key);$write_count=count(writes());$GLOBALS['mode']='ok';ahk_fields_dispatch($key);check(get_option($key)['done'] && count(writes())===$write_count,'Committed timeout is resolved by read-back, without repeat update');
reset_case();$key=key_for();$GLOBALS['mode']='auth_denied';ahk_fields_dispatch($key);$request_count=count($GLOBALS['api_calls']);ahk_fields_dispatch($key);check(get_option($key)['blocked'] && count($GLOBALS['api_calls'])===$request_count,'Authorization denial stops requests');
reset_case();$GLOBALS['fixture_contact']['locationId']='OTHER_LOCATION';$key=key_for();ahk_fields_dispatch($key);check(!writes(),'No cross-location writes');
reset_case();$GLOBALS['mode']='duplicate_contact';$key=key_for();ahk_fields_dispatch($key);check(get_option($key)['blocked'] && !writes(),'Ambiguous Contact never written');
reset_case();$GLOBALS['fixture_contact']['customFields'][]=array('id'=>'NfXz1FqiJhcgVYdYyEpQ','value'=>'UNRECOGNIZED ATTRIBUTION');$key=key_for();ahk_fields_dispatch($key);check(get_option($key)['blocked'] && !writes(),'Unknown existing attribution not replaced with Website');
reset_case();ahk_fields_observe(false,array('method'=>'POST','body'=>'{}'),'https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-1');check(!$GLOBALS['options'],'No work before native forwarding succeeds');
echo "PASS: $checks synthetic Opportunity-field assertions; no network used.\n";
