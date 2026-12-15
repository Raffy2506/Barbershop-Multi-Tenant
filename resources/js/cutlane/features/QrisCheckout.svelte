<script lang="ts">
 import { onMount } from 'svelte';
 import { api, errorText, money, instant } from '../api';
 import { qrMatrix } from '../vendor/qr.js';
 import type { Booking, Payment } from '../types';
 let { booking, path, enabled, reload }: {booking:Booking; path:string; enabled:boolean; reload:()=>Promise<void>} = $props();
 let busy=$state(false), error=$state(''), clock=$state(Date.now()), copied=$state(false);
 let payment=$derived(booking.payment);
 let active=$derived(!!payment&&['creating','pending','review'].includes(payment.status));
 let seconds=$derived(Math.max(0,Math.ceil((((active?payment?.expires_at:null)||booking.hold_until)?instant(((active?payment?.expires_at:null)||booking.hold_until)!).getTime()-clock:0)/1000)));
 let qr=$derived.by(()=>{try{return payment?.qr_content?qrMatrix(payment.qr_content):[];}catch{return [];}});
 let qrPath=$derived(qr.map((row,y)=>row.map((dark,x)=>dark?`M${x+4} ${y+4}h1v1h-1z`:'').join('')).join(''));
 let label=$derived(({paid:'Pembayaran terverifikasi',pending:'Menunggu pembayaran',creating:'Menyiapkan QRIS',review:'Perlu verifikasi DOKU',failed:'Pembayaran gagal',expired:'Pembayaran kedaluwarsa'} as Record<string,string>)[payment?.status||'']||'Bayar dengan QRIS');
 async function action(refresh=false){if(busy)return;busy=true;error='';try{await api<{data:Payment}>(path+'/payment'+(refresh?'/refresh':''),'POST');await reload();}catch(e){error=errorText(e);}finally{busy=false;}}
 async function copy(){if(!payment?.qr_content)return;try{await navigator.clipboard.writeText(payment.qr_content);copied=true;}catch{error='Tidak dapat menyalin QR. Gunakan gambar QR.';}}
 onMount(()=>{const tick=setInterval(()=>clock=Date.now(),1000);const poll=setInterval(()=>{if(active&&!busy&&!document.hidden)void reload();},8000);return()=>{clearInterval(tick);clearInterval(poll);};});
</script>
<section class="cl-qris" aria-label="Pembayaran QRIS">
 <div class="cl-qris-head"><div><span class="cl-muted">DOKU · Sandbox</span><h2>{label}</h2></div><strong class="cl-qris-logo">QRIS</strong></div>
 <div class="cl-qris-total"><span>Total pembayaran</span><strong>{money(booking.total_minor)}</strong></div>
 {#if payment?.status==='paid'}<div class="cl-qris-success" role="status"><span aria-hidden="true">✓</span><div><strong>{booking.status==='confirmed'?'Reservasi dikonfirmasi':'Dana tercatat oleh DOKU'}</strong><p>{booking.status==='confirmed'?'Tunjukkan detail reservasi saat tiba.':'Status reservasi perlu ditinjau pengelola.'}</p></div></div>
 {:else if active}
  {#if qr.length&&seconds>0}<div class="cl-qris-code"><svg viewBox={`0 0 ${qr.length+8} ${qr.length+8}`} shape-rendering="crispEdges" role="img" aria-label="QRIS transaksi sandbox"><rect width="100%" height="100%" fill="white"/><path d={qrPath} fill="black"/></svg></div><div class="cl-qris-time"><span>Batas pembayaran</span><strong>{String(Math.floor(seconds/60)).padStart(2,'0')}:{String(seconds%60).padStart(2,'0')}</strong></div><p>Gunakan simulator resmi DOKU. QR ini bukan untuk pembayaran uang sungguhan.</p><button class="cl-btn secondary" onclick={copy}>{copied?'Konten QR tersalin':'Salin konten QR'}</button><a class="cl-btn secondary" href="https://sandbox.doku.com/qris-simulator/" target="_blank" rel="noopener noreferrer">Buka simulator DOKU ↗</a>
  {:else}<div class="cl-notice">{seconds===0?'Waktu pembayaran berakhir. Slot masih ditahan sampai DOKU memastikan status akhir.':'QR belum tersedia. Status transaksi sedang menunggu konfirmasi provider.'}</div>{/if}
  <button class="cl-btn" disabled={busy} onclick={()=>action(true)}>{busy?'Memeriksa…':'Periksa status pembayaran'}</button><small class="cl-muted" aria-live="polite">Status dimuat ulang setiap 8 detik. Query DOKU dibatasi server.</small>
 {:else if enabled&&booking.status==='pending'&&seconds>0}<p>Buat QRIS dinamis untuk nominal reservasi ini. Pembayaran diverifikasi oleh server.</p><button class="cl-btn" disabled={busy} onclick={()=>action()}>{busy?'Menyiapkan QR…':'Buat kode QRIS →'}</button>
 {:else}<p class="cl-muted">{enabled?'Reservasi ini tidak dapat dibayar lagi.':'Pembayaran online belum dikonfigurasi.'}</p>{/if}
 {#if error}<div class="cl-notice cl-payment-error" role="alert">{error}</div>{/if}
</section>
