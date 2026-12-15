<?php
namespace App\Services\Payments;

use App\Models\{Booking,Payment,PaymentWebhookEvent,Tenant,User};
use App\Tenancy\{TenantContext,TenantTransaction};
use App\Services\{AuditTrail,BookingNotice};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;

final class QrisPayments
{
    public function __construct(private DokuQris $gateway, private TenantTransaction $tx) {}
    public static function ref(Payment $p): string { return str_replace('-', '', $p->reference); }
    public function start(Tenant $tenant, User $actor, string $reference): Payment
    {
        abort_unless(DokuQris::ready(),503,'QRIS belum dikonfigurasi.');
        // Authenticate before creating a payment row; a token failure cannot create a remote QR.
        try { $this->gateway->token(); } catch (\Throwable) { abort(503,'Autentikasi DOKU gagal. Periksa konfigurasi.'); }
        [$payment,$create] = $this->tx->run($tenant,$actor,function($tenant,$user) use($reference){
            $b=Booking::query()->where('reference',$reference)->where('customer_id',$user->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(\App\Policies\BookingPolicy::class)->pay($user,$b),404);
            $existing=$b->payments()->where('provider','doku_qris')->whereIn('status',['creating','pending','paid','review'])->latest('id')->first();
            if($existing) return [$existing,false];
            abort_unless($b->status==='pending' && $b->hold_until?->isFuture() && $b->starts_at->isFuture() && $b->currency==='IDR' && $b->total_minor>0,409,'Reservasi tidak dapat dibayar.');
            abort_if($b->payments()->whereNotIn('status',['failed','expired'])->exists(),409);
            $p=$b->payments()->create(['reference'=>(string)Str::uuid(),'provider'=>'doku_qris','status'=>'creating','currency'=>'IDR','amount_minor'=>$b->total_minor,'expires_at'=>$b->hold_until]);
            app(AuditTrail::class)->record($user,'payment.creating','payment',$p->id);
            return [$p,true];
        });
        if(!$create) return $payment;
        try {
            $d=$this->gateway->generate(self::ref($payment),$payment->amount_minor,$payment->expires_at->setTimezone('Asia/Jakarta')->toIso8601String());
            if((string)($d['responseCode']??'')!=='2004700'||($d['partnerReferenceNo']??null)!==self::ref($payment)||!is_string($d['referenceNo']??null)||strlen($d['referenceNo'])>191||empty($d['referenceNo'])||!is_string($d['qrContent']??null)||strlen($d['qrContent'])>2000||!str_starts_with($d['qrContent'],'000201')) throw new \RuntimeException('Unexpected QR response');
            return $this->tx->run($tenant,null,function()use($payment,$d){
                $p=Payment::query()->lockForUpdate()->findOrFail($payment->id);
                $p->provider_reference=$d['referenceNo'];$p->qr_content=$d['qrContent'];if($p->status==='creating')$p->status='pending';$p->save();return $p;
            });
        } catch (\Throwable $e) {
            // Ambiguous remote outcome: never create another QR or free the hold blindly.
            return $this->tx->run($tenant,null,function()use($payment){$p=Payment::query()->lockForUpdate()->findOrFail($payment->id);if($p->status==='creating'){$p->status='review';$p->save();}return $p;});
        }
    }
    public function reconcile(Tenant $tenant, Payment $payment, ?string $event=null): Payment
    {
        // Network calls outside database locks. Authenticated provider query is authoritative.
        $d=$this->gateway->query(self::ref($payment),$payment->provider_reference ?: self::ref($payment));
        if(($d['originalPartnerReferenceNo']??null)!==self::ref($payment)||($payment->provider_reference && ($d['originalReferenceNo']??null)!==$payment->provider_reference)) throw new \RuntimeException('DOKU reference mismatch');
        $status=(string)($d['latestTransactionStatus']??'');
        $amount=$d['amount']['value']??null;
        if($status==='00' && (!is_string($amount)||!preg_match('/^([0-9]{1,16})\.00$/',$amount,$m)||(int)$m[1]!==$payment->amount_minor||($d['amount']['currency']??null)!=='IDR')) throw new \RuntimeException('DOKU amount mismatch');
        return DB::transaction(function()use($tenant,$payment,$d,$status,$event){
            // Lock tenant even when suspended, so real funds are still recorded.
            $locked=Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            return app(TenantContext::class)->run($locked,function()use($locked,$payment,$d,$status,$event){
                $b=Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);
                $p=Payment::query()->lockForUpdate()->findOrFail($payment->id);
                if($event && PaymentWebhookEvent::query()->where('provider','doku_qris')->where('event_key',$event)->exists()) return $p;
                if($status==='00' && $p->status!=='paid') {
                    if(!$p->provider_reference && is_string($d['originalReferenceNo']??null) && strlen($d['originalReferenceNo'])<=191) $p->provider_reference=$d['originalReferenceNo'];
                    $p->status='paid';$p->paid_at=now();
                    // Hold remains blocking until verified. A late payment must not resurrect a released booking.
                    if($b->status==='pending' && $b->starts_at->isFuture() && $locked->status==='active'){
                        $b->status='confirmed';$b->payment_mode='online';$b->hold_until=null;$b->save();
                        app(BookingNotice::class)->record($b,'confirmed');
                    }
                    app(AuditTrail::class)->record(null,'payment.paid','payment',$p->id);
                } elseif($p->status!=='paid' && in_array($status,['05','06'],true)) {
                    $p->status=$status==='05'?'expired':'failed';
                } elseif($p->status!=='paid' && $status==='03' && $p->qr_content && $p->status==='creating') $p->status='pending';
                $p->last_checked_at=now();$p->save();
                if($event && $p->status==='paid') $p->webhookEvents()->create(['provider'=>'doku_qris','event_key'=>$event,'status'=>'processed','processed_at'=>now()]);
                return $p;
            });
        },3);
    }
    public function present(?Payment $p,bool $owner=false): ?array
    {
        if(!$p)return null;
        return [...$p->only(['reference','status','amount_minor','currency','expires_at','paid_at']), 'qr_content'=>$owner&&$p->status==='pending'&&$p->expires_at?->isFuture()?$p->qr_content:null];
    }
}
