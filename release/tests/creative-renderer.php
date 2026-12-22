<?php
declare(strict_types=1);
require_once __DIR__ . '/../private/CreativeRenderer.php';

$checks = [];
$test = static function (string $label, callable $fn) use (&$checks): void {
    try { $checks[$label] = $fn() === true; }
    catch (Throwable) { $checks[$label] = false; }
};
$deny = static function (callable $fn, string $message): bool {
    try { $fn(); } catch (RuntimeException $e) {
        return $e->getMessage() === $message && $e->getPrevious() === null;
    }
    return false;
};
$id = 'aaaaaaaa-1111-4111-8111-111111111111';
$template = 'bbbbbbbb-2222-4222-8222-222222222222';
$key = 'fictional-test-key-never-live';
$url = "https://cdn.creatomate.com/renders/{$id}.jpg";
$settings = [
    'creatomate' => ['enabled'=>true, 'api_key'=>$key, 'template_id'=>$template,
        'text_element'=>'Main-Title','daily_limit'=>3,'service_id'=>4],
];
$calls = [];
$response = ['http_status'=>202, 'body'=>json_encode(['id'=>$id,'status'=>'planned','url'=>$url,'output_format'=>'jpg'])];
$templateData=['id'=>$template,'name'=>'Approved artwork template','updated_at'=>'2026-12-01T10:00:00.000Z','tags'=>['creative'],'private_note'=>'do not retain','source'=>['output_format'=>'jpg','elements'=>[['type'=>'composition','elements'=>[['type'=>'text','name'=>'Main-Title','text'=>'Placeholder']]],['type'=>'image','source'=>'https://cdn.creatomate.com/demo/poster.jpg']]]];
$templateResponse=['http_status'=>200,'body'=>json_encode($templateData)];
$mock = static function (string $method,string $url,array $headers,?string $json) use (&$calls,&$response,&$templateResponse,$template): array {
    $calls[] = [$method,$url,$headers,$json];
    return $url==='https://api.creatomate.com/v2/templates/'.$template ? $templateResponse : $response;
};
$renderer = new AirCreativeRenderer($settings,$mock);
$alter = static function (array $patch) use ($settings,$mock): AirCreativeRenderer {
    return new AirCreativeRenderer(['creatomate'=>array_replace($settings['creatomate'],$patch)],$mock);
};
$test('ready_mock_config',fn()=> $renderer->ready());
$test('default_disabled',fn()=> !(new AirCreativeRenderer([], $mock))->ready());
$test('disabled_setting',fn()=> !$alter(['enabled'=>false])->ready());
$test('header_injection_key_denied',fn()=> !$alter(['api_key'=>"fake\r\nX-Test: fake"])->ready());
$test('template_url_denied',fn()=> !$alter(['template_id'=>'https://example.test'])->ready());
$test('nontext_element_path_denied',fn()=> !$alter(['text_element'=>'Image.source'])->ready());
$test('budget_bounds_enforced',fn()=> !$alter(['daily_limit'=>11])->ready() && !$alter(['daily_limit'=>0])->ready());
$test('positive_service_required',fn()=> !$alter(['service_id'=>0])->ready());
$test('disabled_calls_never_contact_transport',fn()=> $deny(fn()=> $alter(['enabled'=>false])->create('Copy','nonce'),'Creative renderer is not configured.') && count($calls)===0);
$test('blank_copy_denied',fn()=> $deny(fn()=> $renderer->create('   ','nonce'),'Invalid approved creative input.') && count($calls)===0);
$test('long_copy_denied',fn()=> $deny(fn()=> $renderer->create(str_repeat('a',501),'nonce'),'Invalid approved creative input.') && count($calls)===0);
$test('control_copy_denied',fn()=> $deny(fn()=> $renderer->create("Copy\x00",'nonce'),'Invalid approved creative input.') && count($calls)===0);
$test('invalid_utf8_denied',fn()=> $deny(fn()=> $renderer->create("\xFF",'nonce'),'Invalid approved creative input.') && count($calls)===0);
$test('nonce_path_denied',fn()=> $deny(fn()=> $renderer->create('Copy','../other'),'Invalid approved creative input.') && count($calls)===0);
$test('create_valid',fn()=> $renderer->create('Approved café','nonce-123') === ['id'=>$id,'status'=>'planned','url'=>null]);
$test('post_fixed_host_and_headers',fn()=> $calls[1][0]==='POST' && $calls[1][1]==='https://api.creatomate.com/v2/renders' && $calls[1][2]===['Authorization: Bearer '.$key,'Accept: application/json','Content-Type: application/json']);
$test('post_only_approved_text_dimensions_nonce',fn()=> json_decode($calls[1][3],true)===['template_id'=>$template,'modifications'=>['Main-Title.text'=>'Approved café','output_format'=>'jpg'],'max_width'=>1080,'max_height'=>1080,'metadata'=>'nonce-123']);
$test('status_path_injection_denied',fn()=> $deny(fn()=> $renderer->status($id.'/../other'),'Invalid creative render identifier.') && count($calls)===2);
$response = ['http_status'=>200,'body'=>json_encode(['id'=>$id,'status'=>'succeeded','url'=>$url,'output_format'=>'jpg'])];
$test('status_success_jpg',fn()=> $renderer->status($id)===['id'=>$id,'status'=>'succeeded','url'=>$url]);
$test('get_fixed_host_path_no_body',fn()=> $calls[2][0]==='GET' && $calls[2][1]==='https://api.creatomate.com/v2/renders/'.$id && $calls[2][3]===null);
$response['body']=json_encode(['id'=>$id,'status'=>'succeeded','url'=>"https://cdn.creatomate.com/renders/{$id}.png",'output_format'=>'png']);
$test('status_success_png',fn()=> $renderer->status($id)['url']==="https://cdn.creatomate.com/renders/{$id}.png");
foreach (['planned','waiting','transcribing','rendering','failed'] as $state) {
    $response['body']=json_encode(['id'=>$id,'status'=>$state,'url'=>'https://untrusted.example.test','error_message'=>'secret provider detail']);
    $test('state_'.$state.'_hides_url_and_details',fn()=> $renderer->status($id)===['id'=>$id,'status'=>$state,'url'=>null]);
}
$response['body']=json_encode(['id'=>$template,'status'=>'planned']);
$test('response_id_must_match',fn()=> $deny(fn()=> $renderer->status($id),'Invalid creative renderer response.'));
$response['body']=json_encode(['id'=>$id,'status'=>'queued-other']);
$test('unknown_status_denied',fn()=> $deny(fn()=> $renderer->status($id),'Invalid creative renderer response.'));
$response['body']=json_encode(['id'=>$id,'status'=>'planned','output_format'=>'mp4']);
$test('nonimage_pending_denied',fn()=> $deny(fn()=> $renderer->status($id),'Invalid creative renderer response.'));
$response['body']=json_encode(['id'=>$id,'status'=>'planned','template_id'=>$id]);
$test('unexpected_template_denied',fn()=> $deny(fn()=> $renderer->status($id),'Invalid creative renderer response.'));
foreach ([
    'insecure'=>'http://cdn.creatomate.com/renders/'.$id.'.jpg',
    'wrong_host'=>'https://cdn.creatomate.com.attacker.test/renders/'.$id.'.jpg',
    'userinfo'=>'https://cdn.creatomate.com@attacker.test/renders/'.$id.'.jpg',
    'query'=>$url.'?download=1','fragment'=>$url.'#x',
    'wrong_id'=>'https://cdn.creatomate.com/renders/'.$template.'.jpg',
    'video'=>'https://cdn.creatomate.com/renders/'.$id.'.mp4',
    'subpath'=>'https://cdn.creatomate.com/renders/extra/'.$id.'.jpg',
] as $label=>$bad) {
    $response['body']=json_encode(['id'=>$id,'status'=>'succeeded','url'=>$bad]);
    $test('url_denied_'.$label,fn()=> $deny(fn()=> $renderer->status($id),'Invalid creative renderer image.'));
}
$response['body']=json_encode(['id'=>$id,'status'=>'succeeded','url'=>$url,'output_format'=>'png']);
$test('image_format_mismatch_denied',fn()=> $deny(fn()=> $renderer->status($id),'Invalid creative renderer image.'));
$response=['http_status'=>302,'body'=>json_encode(['id'=>$id,'status'=>'planned'])];
$test('redirect_response_denied',fn()=> $deny(fn()=> $renderer->create('Copy','nonce'),'Creative renderer request failed.'));
$response=['http_status'=>200,'body'=>'{bad json'];
$test('malformed_response_denied',fn()=> $deny(fn()=> $renderer->status($id),'Creative renderer request failed.'));
$response['body']=str_repeat(' ',262145);
$test('response_cap_enforced',fn()=> $deny(fn()=> $renderer->status($id),'Creative renderer request failed.'));
$response['body']=json_encode([['id'=>$id,'status'=>'planned']]);
$test('response_list_denied',fn()=> $deny(fn()=> $renderer->status($id),'Creative renderer request failed.'));
$response['body']=json_encode(['id'=>$id,'status'=>'planned','errors'=>[$key]]);
$test('provider_error_details_hidden',fn()=> $deny(fn()=> $renderer->status($id),'Creative renderer request failed.'));
$response['body']=json_encode(['id'=>$id,'status'=>'planned','warnings'=>['Bad template property']]);
$test('provider_warnings_denied',fn()=> $deny(fn()=> $renderer->status($id),'Creative renderer request failed.'));
$throws = new AirCreativeRenderer($settings, static function () use ($key): array {throw new RuntimeException($key);});
$test('transport_error_details_hidden',fn()=> $deny(fn()=> $throws->status($id),'Creative renderer request failed.'));

$test('template_metadata_check_fixed_endpoint',function()use($renderer,$template,&$calls){$r=$renderer->checkApprovedTemplate();$last=end($calls);return $r===['id'=>$template,'name'=>'Approved artwork template','updated_at'=>'2026-12-01T10:00:00.000Z']&&$last[0]==='GET'&&$last[1]==='https://api.creatomate.com/v2/templates/'.$template&&$last[3]===null;});
$templateResponse['body']=json_encode(array_replace($templateData,['id'=>$id]));
$test('wrong_template_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Approved creative template not found.'));
$templateResponse['body']=json_encode([$templateData]);
$test('malformed_template_list_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Creative renderer request failed.'));
$templateResponse['body']=json_encode(array_replace($templateData,['updated_at'=>'invalid']));
$test('malformed_template_metadata_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Invalid creative template metadata.'));
foreach([
 'video_output'=>['output_format'=>'mp4','elements'=>[['type'=>'text','name'=>'Main-Title']]],
 'missing_output'=>['elements'=>[['type'=>'text','name'=>'Main-Title']]],
] as $label=>$source){
 $templateResponse['body']=json_encode(array_replace($templateData,['source'=>$source]));
 $test('template_'.$label.'_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Approved template must explicitly produce an image.'));
}
foreach([
 'wrong_type'=>[['type'=>'shape','name'=>'Main-Title']],
 'missing_name'=>[['type'=>'text','name'=>'Wrong']],
 'duplicate_case'=>[['type'=>'text','name'=>'Main-Title'],['type'=>'text','name'=>'MAIN-TITLE']],
] as $label=>$elements){
 $templateResponse['body']=json_encode(array_replace($templateData,['source'=>['output_format'=>'png','elements'=>$elements]]));
 $test('template_'.$label.'_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Approved template requires one named text element.'));
}
foreach([
 'video_element'=>['type'=>'video'],
 'audio_element'=>['type'=>'audio'],
 'provider'=>['type'=>'image','provider'=>'unknown','source'=>'text'],
 'transcript'=>['type'=>'text','transcript_source'=>'external'],
] as $label=>$element){
 $templateResponse['body']=json_encode(array_replace($templateData,['source'=>['output_format'=>'png','elements'=>[['type'=>'text','name'=>'Main-Title'],$element]]]));
 $test('template_'.$label.'_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Unsupported creative template elements.'));
}
foreach(['https://example.test/asset.jpg','https://cdn.creatomate.com/asset.jpg?x=1','https://cdn.creatomate.com.fake.test/asset.jpg','https://cdn.creatomate.com/demo/../asset.jpg'] as $index=>$asset){
 $templateResponse['body']=json_encode(array_replace($templateData,['source'=>['output_format'=>'jpg','elements'=>[['type'=>'text','name'=>'Main-Title'],['type'=>'image','source'=>$asset]]]]));
 $test('template_external_asset_'.$index.'_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Unsupported creative template assets.'));
}
$templateResponse['body']=json_encode(array_replace($templateData,['source'=>['output_format'=>'png','elements'=>[['type'=>'text','name'=>'Main-Title']], 'fonts'=>[['source'=>'https://untrusted.test/font.otf']]]]));
$test('template_remote_font_denied',fn()=> $deny(fn()=> $renderer->checkApprovedTemplate(),'Unsupported creative template assets.'));
$templateResponse['body']=json_encode(array_replace($templateData,['source'=>['output_format'=>'mp4','elements'=>[['type'=>'text','name'=>'Main-Title']]]]));
$test('paid_render_stops_when_template_changed',function()use($renderer,$deny,&$calls){$n=count($calls);return $deny(fn()=> $renderer->create('Approved copy','nonce-123'),'Approved template must explicitly produce an image.')&&count($calls)===$n+1&&end($calls)[0]==='GET';});
$templateResponse['body']=json_encode(array_replace($templateData,['source'=>['output_format'=>'png','elements'=>[['type'=>'text','name'=>'MAIN-TITLE']]]]));
$response=['http_status'=>202,'body'=>json_encode(['id'=>$id,'status'=>'planned','output_format'=>'png'])];
$test('static_png_override_from_preflight',function()use($renderer,&$calls){$r=$renderer->create('Approved copy','nonce-123');return $r['status']==='planned'&&json_decode(end($calls)[3],true)['modifications']['output_format']==='png';});
$passed=count(array_filter($checks));
echo json_encode(['passed'=>$passed,'total'=>count($checks),'all_passed'=>$passed===count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),PHP_EOL;
if ($passed !== count($checks)) {exit(1);}
