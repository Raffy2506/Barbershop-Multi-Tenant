<?php
namespace App\Http\Controllers\Backend;

use App\Models\{Booking,Payment,Tenant,User};
use App\Policies\BookingPolicy;
use App\Services\Payments\{DokuQris,QrisPayments};
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class PaymentController
{
    public function start(Request $request,string $tenantSlug,string $reference,QrisPayments $payments, TenantContext $context): JsonResponse
    {
        $b=Booking::query()->where('reference',$reference)->firstOrFail();
        abort_unless(app(BookingPolicy::class)->pay($request->user(),$b),404);
        $p=$payments->start($context->current(),$request->user(),$reference);
        return response()->json(['data'=>$payments->present($p,true)]);
    }
    public function refresh(Request $request,string $tenantSlug,string $reference,QrisPayments $payments,TenantContext $context): JsonResponse
    {
        $b=Booking::query()->where('reference',$reference)->firstOrFail();
        abort_unless(app(BookingPolicy::class)->pay($request->user(),$b),404);
        $p=$b->payments()->where('provider','doku_qris')->latest('id')->firstOrFail();
        if(in_array($p->status,['pending','review','creating'],true)&&$p->created_at->lte(now()->subSeconds(60))) {
            // Shared throttle with scheduler; never query on each UI poll.
            if (DB::table('payments')->where('id',$p->id)->where(fn($q)=>$q->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subSeconds(60)))->update(['last_checked_at'=>now()])) {
                try{$p=$payments->reconcile($context->current(),$p);}catch(\Throwable){return response()->json(['message'=>'Status DOKU belum dapat diverifikasi.'],503);}
            }
        }
        return response()->json(['data'=>$payments->present($p,true)]);
    }
    public function webhook(Request $r,QrisPayments $payments,TenantContext $context): JsonResponse
    {
        abort_unless(config('doku.enabled')&&filled(config('doku.secret_key'))&&filled(config('doku.client_id')),503);
        $client=(string)$r->header('Client-Id');$id=(string)$r->header('Request-Id');$time=(string)$r->header('Request-Timestamp');$sig=(string)$r->header('Signature');$raw=$r->getContent();
        abort_unless($client===config('doku.client_id')&&$id!==''&&strlen($id)<=128&&$time!==''&&strlen($raw)<=32768,401);
        $expected=DokuQris::notificationSignature($client,$id,$time,$r->getPathInfo(),$raw,config('doku.secret_key'));
        abort_unless(hash_equals($expected,$sig),401);
        $d=json_decode($raw,true);$ref=data_get($d,'order.invoice_number');
        abort_unless(is_string($ref)&&preg_match('/^[a-f0-9]{32}$/D',$ref)&&data_get($d,'service.id')==='QRIS',422);
        $uuid=substr($ref,0,8).'-'.substr($ref,8,4).'-'.substr($ref,12,4).'-'.substr($ref,16,4).'-'.substr($ref,20);
        $row=DB::table('payments')->where('reference',$uuid)->where('provider','doku_qris')->first();
        abort_unless($row,404);
        $amount=data_get($d,'order.amount');
        abort_unless((is_int($amount)||is_float($amount)||is_string($amount))&&preg_match('/^\d+(?:\.0{1,2})?$/D',(string)$amount)&&(float)$amount===(float)$row->amount_minor,422);
        $tenant=Tenant::query()->findOrFail($row->tenant_id);
        return $context->run($tenant,function()use($tenant,$row,$payments,$d,$id){
            $event=hash('sha256',$id.'|'.$row->reference);
            if(DB::table('payment_webhook_events')->where('provider','doku_qris')->where('event_key',$event)->exists())return response()->json(['status'=>'OK']);
            $p=Payment::query()->findOrFail($row->id);
            try{$p=$payments->reconcile($tenant,$p, $event);}catch(\Throwable){return response()->json(['message'=>'Verification pending'],503);}
            // If a successful notification is ahead of the query, ask DOKU to retry; scheduler also reconciles.
            return response()->json(['status'=>$p->status==='paid'?'OK':'PENDING'],data_get($d,'transaction.status')==='SUCCESS'&&$p->status!=='paid'?503:200);
        });
    }
}
