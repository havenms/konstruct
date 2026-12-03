<?php
/**
 * Plugin Name: AHK Website Opportunity Fields
 * Description: Syncs only Property Address and blank Lead Source fields after accepted website intake.
 */
if (!defined('ABSPATH')) { exit; }

function ahk_fields_value($entity, $id) {
    foreach (isset($entity['customFields']) && is_array($entity['customFields']) ? $entity['customFields'] : array() as $field) {
        if (!isset($field['id']) || $field['id'] !== $id) { continue; }
        foreach (array('value','fieldValue','field_value') as $key) {
            if (!array_key_exists($key,$field)) { continue; }
            $v=$field[$key];
            if (is_array($v) && count($v)===1 && is_scalar(reset($v))) { $v=reset($v); }
            return is_scalar($v)?trim((string)$v):'';
        }
    }
    return '';
}

function ahk_fields_core($o) {
    return array_intersect_key($o,array_flip(array('id','contactId','pipelineId','pipelineStageId','status','assignedTo','name','source','monetaryValue')));
}

function ahk_fields_retry($key,$entry,$error) {
    $entry['error']=$error;
    $entry['attempts']=(isset($entry['attempts'])?(int)$entry['attempts']:0)+1;
    $entry['blocked']=(bool)preg_match('/_http_(400|401|403|422)$/D',$error) || in_array($error,array('ambiguous_contact','ambiguous_open_opportunity','unsupported_contact_source'),true);
    update_option($key,$entry,false);
    if (!$entry['blocked'] && $entry['attempts']<8 && !wp_next_scheduled('ahk_fields_dispatch',array($key))) {
        wp_schedule_single_event(time()+min(3600,30*pow(2,$entry['attempts'])),'ahk_fields_dispatch',array($key));
    }
}

function ahk_fields_dispatch($key) {
    if (!preg_match('/^ahk_field_sync_[a-f0-9]{64}$/D',$key) || !function_exists('ahk_inbox_api') || !ahk_inbox_config()) { return; }
    $entry=get_option($key,array());
    if (empty($entry['email']) || !empty($entry['done']) || !empty($entry['blocked'])) { return; }
    $lock=get_option($key.'_lock',0);
    if ($lock && (int)$lock<time()-300) { delete_option($key.'_lock'); }
    if (!add_option($key.'_lock',time(),'',false)) { return; }
    $contact_lock=null;
    try {
        $r=ahk_inbox_api('GET','/contacts/?'.http_build_query(array('locationId'=>'dxXZxNmnEaDuqgVSIyxr','query'=>$entry['email'],'limit'=>100)));
        if ($r['code']!==200) { ahk_fields_retry($key,$entry,'contact_search_http_'.$r['code']); return; }
        $contacts=isset($r['data']['contacts']) && is_array($r['data']['contacts'])?$r['data']['contacts']:array();
        $matches=array_values(array_filter($contacts,function($c) use($entry) { return isset($c['id'],$c['email'],$c['locationId']) && strtolower($c['email'])===$entry['email'] && $c['locationId']==='dxXZxNmnEaDuqgVSIyxr' && preg_match('/^[A-Za-z0-9]{10,64}$/D',$c['id']); }));
        $meta=isset($r['data']['meta'])?$r['data']['meta']:array();
        $more=!empty($meta['nextPage']) || (isset($meta['total'])?(int)$meta['total']>count($contacts):count($contacts)>=100);
        if (count($matches)!==1 || $more) { ahk_fields_retry($key,$entry,count($matches)===0?'contact_not_ready':'ambiguous_contact'); return; }
        $cid=$matches[0]['id'];$entry['contact_id']=$cid;
        $contact_lock='ahk_fields_contact_lock_'.hash('sha256',$cid);
        $t=get_option($contact_lock,0);if ($t && (int)$t<time()-300) { delete_option($contact_lock); }
        if (!add_option($contact_lock,time(),'',false)) { $contact_lock=null;ahk_fields_retry($key,$entry,'contact_sync_busy');return; }
        $r=ahk_inbox_api('GET','/contacts/'.rawurlencode($cid));
        $c=isset($r['data']['contact'])?$r['data']['contact']:array();
        if ($r['code']!==200 || !isset($c['id'],$c['email'],$c['locationId']) || $c['id']!==$cid || strtolower($c['email'])!==$entry['email'] || $c['locationId']!=='dxXZxNmnEaDuqgVSIyxr') { ahk_fields_retry($key,$entry,'contact_read_http_'.$r['code']);return; }
        $contact_source=ahk_fields_value($c,'NfXz1FqiJhcgVYdYyEpQ');
        if ($contact_source==='') {
            $r=ahk_inbox_api('PUT','/contacts/'.rawurlencode($cid),array('customFields'=>array(array('id'=>'NfXz1FqiJhcgVYdYyEpQ','field_value'=>'Website'))));
            if ($r['code']<200 || $r['code']>=300) { ahk_fields_retry($key,$entry,'contact_update_http_'.$r['code']);return; }
            $r=ahk_inbox_api('GET','/contacts/'.rawurlencode($cid));
            $c=isset($r['data']['contact'])?$r['data']['contact']:array();
            if ($r['code']!==200 || ahk_fields_value($c,'NfXz1FqiJhcgVYdYyEpQ')!=='Website') { ahk_fields_retry($key,$entry,'contact_source_verification_pending');return; }
            $contact_source='Website';
        }
        $op_options=array('Cold Call','Direct Mail','Facebook','Facebook Ad','Google','Leadzolo','Other','Referral','Website','Wholesaler','PPL Other','DfD','Bandit Sign');
        $mapped_source=null;foreach ($op_options as $option) { if (strcasecmp($contact_source,$option)===0) {$mapped_source=$option;break;} }
        if ($mapped_source===null) { ahk_fields_retry($key,$entry,'unsupported_contact_source');return; }
        $address=ahk_fields_value($c,'0FdwopFLT06FB6d9Z3Gg');
        if ($address==='' && !empty($c['address1']) && is_scalar($c['address1'])) { $address=trim((string)$c['address1']); }
        // Wait for native step-two Contact persistence; an older deferred event must not revert newer data.
        if (!empty($entry['submitted_address']) && $address!==$entry['submitted_address']) { ahk_fields_retry($key,$entry,'contact_address_not_current_for_submission');return; }
        $r=ahk_inbox_api('GET','/opportunities/search?'.http_build_query(array('location_id'=>'dxXZxNmnEaDuqgVSIyxr','contact_id'=>$cid,'limit'=>100)));
        if ($r['code']!==200) { ahk_fields_retry($key,$entry,'opportunity_search_http_'.$r['code']);return; }
        $all=isset($r['data']['opportunities']) && is_array($r['data']['opportunities'])?$r['data']['opportunities']:array();
        $meta=isset($r['data']['meta'])?$r['data']['meta']:array();
        $more=!empty($meta['nextPage']) || (isset($meta['total'])?(int)$meta['total']>count($all):count($all)>=100);
        $ops=array_values(array_filter($all,function($o) use($cid) { return isset($o['id'],$o['contactId'],$o['pipelineId'],$o['status']) && $o['contactId']===$cid && $o['pipelineId']==='c6FgdC0G0ltPsNxd42aQ' && $o['status']==='open' && preg_match('/^[A-Za-z0-9]{10,64}$/D',$o['id']); }));
        if (count($ops)!==1 || $more) { ahk_fields_retry($key,$entry,count($ops)===0?'open_opportunity_not_ready':'ambiguous_open_opportunity');return; }
        $oid=$ops[0]['id'];$entry['opportunity_id']=$oid;
        $r=ahk_inbox_api('GET','/opportunities/'.rawurlencode($oid));$o=isset($r['data']['opportunity'])?$r['data']['opportunity']:array();
        if ($r['code']!==200 || !isset($o['id'],$o['contactId'],$o['pipelineId'],$o['status']) || $o['id']!==$oid || $o['contactId']!==$cid || $o['pipelineId']!=='c6FgdC0G0ltPsNxd42aQ' || $o['status']!=='open') { ahk_fields_retry($key,$entry,'opportunity_read_http_'.$r['code']);return; }
        $before=ahk_fields_core($o);$changes=array();
        $old_address=ahk_fields_value($o,'I8N8WxWcsnVapNhHv0O3');
        $expected_address=$old_address;
        if ($address!=='' && ($old_address==='' || !empty($entry['submitted_address']))) { $expected_address=$address;if ($old_address!==$address) {$changes[]=array('id'=>'I8N8WxWcsnVapNhHv0O3','field_value'=>$address);} }
        $old_source=ahk_fields_value($o,'tBXCHjAlRtpftovWm3rj');$expected_source=$old_source;
        if ($old_source==='') { $expected_source=$mapped_source;$changes[]=array('id'=>'tBXCHjAlRtpftovWm3rj','field_value'=>$mapped_source); }
        if ($changes) {
            $r=ahk_inbox_api('PUT','/opportunities/'.rawurlencode($oid),array('customFields'=>$changes));
            if ($r['code']<200 || $r['code']>=300) { ahk_fields_retry($key,$entry,'opportunity_update_http_'.$r['code']);return; }
        }
        $r=ahk_inbox_api('GET','/opportunities/'.rawurlencode($oid));$after=isset($r['data']['opportunity'])?$r['data']['opportunity']:array();
        if ($r['code']!==200 || ahk_fields_core($after)!==$before || ahk_fields_value($after,'I8N8WxWcsnVapNhHv0O3')!==$expected_address || ahk_fields_value($after,'tBXCHjAlRtpftovWm3rj')!==$expected_source) { ahk_fields_retry($key,$entry,'opportunity_verification_pending');return; }
        $entry['done']=true;$entry['error']=null;$entry['core_preserved']=true;$entry['property_address_present']=$expected_address!=='';$entry['lead_source']=$expected_source;
        update_option($key,$entry,false);
    } catch (Throwable $e) { ahk_fields_retry($key,$entry,'runtime_error'); }
    finally { if ($contact_lock!==null) {delete_option($contact_lock);}delete_option($key.'_lock'); }
}
add_action('ahk_fields_dispatch','ahk_fields_dispatch');

function ahk_fields_observe($preempt,$args,$url) {
    $routes=array('https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-1'=>'step-1','https://affordablehomeking.com/wp-json/ahk-ghl/v1/step-2'=>'step-2','https://affordablehomeking.com/wp-json/ahk-ghl/v1/elementor-contact'=>'elementor-contact','https://affordablehomeking.com/wp-json/ahk-ghl/v1/elementor-offer'=>'elementor-offer');
    if (!isset($routes[$url]) || !is_array($preempt) || is_wp_error($preempt) || wp_remote_retrieve_response_code($preempt)<200 || wp_remote_retrieve_response_code($preempt)>=300 || strtoupper(isset($args['method'])?$args['method']:'')!=='POST' || !function_exists('ahk_inbox_config') || !ahk_inbox_config()) {return $preempt;}
    $body=isset($args['body']) && is_string($args['body'])?json_decode($args['body'],true):null;
    $data=is_array($body) && isset($body['formData'])?$body['formData']:null;
    if (!is_array($data) || empty($data['email']) || !is_string($data['email']) || !is_email($data['email'])) {return $preempt;}
    $request=json_decode(file_get_contents('php://input'),true);
    $uuid=isset($_POST['ahk_submission_uuid'])?(string)$_POST['ahk_submission_uuid']:(isset($request['submission_uuid'])?(string)$request['submission_uuid']:'');
    ksort($data);$identity=$routes[$url].':'.(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$uuid)?$uuid.':'.strtolower($data['email']):wp_json_encode($data));
    $key='ahk_field_sync_'.hash('sha256',$identity);
    $entry=array('email'=>strtolower($data['email']),'route'=>$routes[$url],'created_at'=>gmdate('c'),'submitted_address'=>isset($data['property_address']) && is_scalar($data['property_address'])?trim(sanitize_textarea_field((string)$data['property_address'])):'','attempts'=>0,'done'=>false);
    if (add_option($key,$entry,'',false)) {
        $recent=get_option('ahk_fields_recent',array());$recent[]=$key;update_option('ahk_fields_recent',array_slice(array_unique($recent),-100),false);
        wp_schedule_single_event(time()+60,'ahk_fields_dispatch',array($key));
        add_action('shutdown',function() use($key) {ahk_fields_dispatch($key);});
    }
    return $preempt;
}
add_filter('pre_http_request','ahk_fields_observe',27,3);
add_action('admin_menu',function(){add_management_page('AHK opportunity fields','AHK opportunity fields','manage_options','ahk-opportunity-fields',function(){if(!current_user_can('manage_options'))return;echo '<div class="wrap"><h1>AHK opportunity fields</h1><p>Only address and blank Lead Source fields are synchronized. No Opportunities are created. No outbound messages.</p><pre>';foreach(array_reverse(get_option('ahk_fields_recent',array())) as $key){$e=get_option($key,array());$safe=array_intersect_key($e,array_flip(array('route','created_at','done','attempts','error','blocked','contact_id','opportunity_id','core_preserved','property_address_present','lead_source')));echo esc_html(wp_json_encode($safe))."\n";}echo '</pre></div>';});});
