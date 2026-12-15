<?php

use App\Models\{BarberProfile,Service,Tenant,User};
use App\Services\Payments\DokuQris;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\{DB,Http,Cache};
use Illuminate\Support\Str;

beforeEach(function(){
    $this->seed(DemoSeeder::class);
    Http::preventStrayRequests();
    Cache::flush();
    $this->keyFile=tempnam(sys_get_temp_dir(),'cutlane-test-key-');
    $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key,$pem);
    file_put_contents($this->keyFile,$pem);
    config(['doku.enabled'=>true,'doku.client_id'=>'TEST-CLIENT','doku.secret_key'=>'test-secret','doku.private_key_path'=>$this->keyFile,'doku.merchant_id'=>'test-merchant','doku.terminal_id'=>'K45','doku.postal_code'=>'13120']);
});
afterEach(function(){if(isset($this->keyFile)&&is_file($this->keyFile))unlink($this->keyFile);});

function createQrisBooking($test): string {
    $tenant=Tenant::where('slug','north')->firstOrFail();
    $payload=app(TenantContext::class)->run($tenant,fn()=>['request_key'=>(string)Str::uuid(),'barber_id'=>BarberProfile::query()->firstOrFail()->id,'service_ids'=>[Service::where('slug','haircut')->firstOrFail()->id],'starts_at'=>now('Asia/Jakarta')->next('Monday')->setTime(15,0)->format('Y-m-d\TH:i:sP')]);
    return $test->actingAs(User::where('email','customer@cutlane.test')->firstOrFail())->postJson('/backend/tenants/north/bookings',$payload)->assertCreated()->json('data.reference');
}

test('QRIS is generated once and signed notification confirms only after authenticated query',function(){
    $reference=createQrisBooking($this);
    $partnerRef=null;$queryStatus='03';$queryAmount='75000.00';$generateCount=0;
    Http::fake(function($request)use(&$partnerRef,&$queryStatus,&$queryAmount,&$generateCount){
        if(str_ends_with($request->url(),'/access-token/b2b'))return Http::response(['responseCode'=>'2007300','accessToken'=>'sandbox-token','expiresIn'=>900]);
        if(str_ends_with($request->url(),'/qr-mpm-generate')){
            $generateCount++;$partnerRef=$request['partnerReferenceNo'];expect($request['amount']['value'])->toBe('75000.00');
            return Http::response(['responseCode'=>'2004700','referenceNo'=>'remote-reference','partnerReferenceNo'=>$partnerRef,'qrContent'=>'000201TEST']);
        }
        if(str_ends_with($request->url(),'/qr-mpm-query'))return Http::response(['responseCode'=>'2005100','originalReferenceNo'=>'remote-reference','originalPartnerReferenceNo'=>$partnerRef,'latestTransactionStatus'=>$queryStatus,'amount'=>['value'=>$queryAmount,'currency'=>'IDR']]);
        throw new RuntimeException('Unexpected remote request');
    });
    $path='/backend/tenants/north/bookings/'.$reference;
    $this->postJson($path.'/payment')->assertOk()->assertJsonPath('data.status','pending');
    $this->postJson($path.'/payment')->assertOk();expect($generateCount)->toBe(1);
    $url='/api/payments/doku/notify';$time=now()->utc()->format('Y-m-d\TH:i:s\Z');$id='notification-1';
    $payload=['service'=>['id'=>'QRIS'],'order'=>['invoice_number'=>$partnerRef,'amount'=>75000],'transaction'=>['status'=>'SUCCESS']];
    $raw=json_encode($payload,JSON_UNESCAPED_SLASHES);
    $headers=['HTTP_CLIENT_ID'=>'TEST-CLIENT','HTTP_REQUEST_ID'=>$id,'HTTP_REQUEST_TIMESTAMP'=>$time,'HTTP_SIGNATURE'=>DokuQris::notificationSignature('TEST-CLIENT',$id,$time,$url,$raw,'test-secret'),'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json'];
    $this->call('POST',$url,[],[],[],[...$headers,'HTTP_SIGNATURE'=>'wrong'],$raw)->assertUnauthorized();
    $this->call('POST',$url,[],[],[],$headers,$raw)->assertStatus(503); // query still pending
    $queryStatus='00';$queryAmount='100.00';
    $this->call('POST',$url,[],[],[],$headers,$raw)->assertStatus(503); // mismatched amount
    $queryAmount='75000.00';
    $this->call('POST',$url,[],[],[],$headers,$raw)->assertOk();
    $this->call('POST',$url,[],[],[],$headers,$raw)->assertOk();
    $this->getJson($path)->assertOk()->assertJsonPath('data.status','confirmed')->assertJsonPath('data.payment.status','paid');
    expect(DB::table('payment_webhook_events')->where('provider','doku_qris')->count())->toBe(1);
    $this->actingAs(User::factory()->create())->postJson($path.'/payment')->assertNotFound();
});

test('catalog requests do not consume booking write quota',function(){
    $this->actingAs(User::where('email','customer@cutlane.test')->firstOrFail());
    for($i=0;$i<12;$i++)$this->getJson('/backend/tenants/north/catalog')->assertOk();
    createQrisBooking($this);
});
