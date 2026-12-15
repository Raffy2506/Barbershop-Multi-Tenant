<script lang="ts">
    import { onMount } from 'svelte';
    import { Link } from '@inertiajs/svelte';
    import { api, errorText, money, dateTime, tenantApi, instant } from '../api';
    import { urls } from '../urls';
    import type { Area, Booking } from '../types';
    import Status from '../components/Status.svelte';
    import QrisCheckout from './QrisCheckout.svelte';
    import Feedback from '../components/Feedback.svelte';
    let { area, slug, reference, payAtVenue, qrisEnabled = false, barberIds = [] }: {
        area: Area;
        slug: string;
        reference: string;
        payAtVenue: boolean;
        qrisEnabled?: boolean;
        barberIds?: number[];
    } = $props();
    let booking = $state<Booking | null>(null), busy = $state(true), error = $state(''), message = $state(''), reschedule = $state(''), offset = $state('+07:00'), confirmAction = $state('');
    const path = $derived(tenantApi(slug) + '/bookings/' + encodeURIComponent(reference));
    let allowed = $derived(area === 'partner' || area === 'customer');
    let operator = $derived(area === 'partner' || (area === 'barber' && barberIds.includes(booking?.barber_profile_id ?? -1)));
    let hasPaymentLock = $derived(!!booking?.payment && ['creating','pending','paid','review'].includes(booking.payment.status));
    let canChange = $derived(!!booking && !hasPaymentLock && (['pending', 'confirmed'].includes(booking.status)) && instant(booking.starts_at) > new Date() && (booking.status === 'pending' || booking.payment_mode === 'at_venue'));
    async function load(silent = false) { if(!silent) {busy = true; error = '';} try {
        booking = (await api<{
            data: Booking;
        }>(path)).data;
    }
    catch (e) {
        if(!silent) error = errorText(e);
    }
    finally {
        if(!silent) busy = false;
    } }
    async function mutate(action: string) { busy = true; error = ''; message = ''; try {
        if (action === 'venue')
            await api(path + '/confirm-at-venue', 'POST');
        else if (action === 'reschedule')
            await api(path + '/reschedule', 'PATCH', { starts_at: reschedule + ':00' + offset });
        else
            await api(path + '/status', 'PATCH', { status: action });
        message = 'Reservasi diperbarui.';
        confirmAction = '';
        await load();
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<div class="cl-head"><div><h1>Detail reservasi.</h1><p class="cl-mono" style="overflow-wrap:anywhere">{reference}</p></div><Link class="cl-textlink" href={urls.area(area,area==='customer'?'reservations':'bookings',slug)}>← Semua reservasi</Link></div>
<Feedback {busy} {error} retry={()=>load()}/>{#if message}<div class="cl-notice" role="status">{message}</div>{/if}
{#if booking}<div class="cl-grid"><section class="cl-panel"><div class="cl-panel-head"><h2>Detail kunjungan</h2><Status value={booking.status}/></div><div class="cl-panel-body"><div class="cl-row"><span>Tenant</span><strong>{slug}</strong></div><div class="cl-row"><span>Cabang / kapster</span><strong>#{booking.branch_id} / #{booking.barber_profile_id}</strong></div><div class="cl-row"><span>Mulai (WIB)</span><strong>{dateTime(booking.starts_at)}</strong></div><div class="cl-row"><span>Selesai (WIB)</span><strong>{dateTime(booking.ends_at)}</strong></div>{#each booking.items||[] as item}<div class="cl-row"><span>{item.service_name}<small>{item.duration_minutes} menit</small></span><strong>{money(item.price_minor)}</strong></div>{/each}{#if booking.notes}<div class="cl-row"><span>Catatan</span><span>{booking.notes}</span></div>{/if}<div class="cl-row"><strong>Total</strong><h2>{money(booking.total_minor)}</h2></div></div></section><aside class="cl-panel"><div class="cl-panel-head"><h2>Status & tindakan</h2></div><div class="cl-panel-body cl-flow">{#if area==='customer'&&(qrisEnabled||booking.payment)}<QrisCheckout {booking} {path} enabled={qrisEnabled} reload={()=>load(true)}/>{/if}<p>Mode pembayaran: <strong>{booking.payment_mode==='at_venue'?'Bayar di tempat (bukan bukti lunas)':booking.payment?.status==='paid'?'QRIS · Lunas':booking.payment?'QRIS · '+({pending:'Menunggu',review:'Verifikasi',creating:'Diproses',failed:'Gagal',expired:'Kedaluwarsa'} as Record<string,string>)[booking.payment.status]:'Belum ada pembayaran online'}</strong>.</p>{#if booking.hold_until&&booking.status==='pending'}<p>Penahanan slot sampai {dateTime(booking.hold_until)} WIB. Status dapat berubah setelah scheduler berjalan.</p>{/if}{#if area==='partner'&&payAtVenue&&booking.status==='pending'&&!hasPaymentLock}<button class="cl-btn" disabled={busy} onclick={()=>confirmAction='venue'}>Konfirmasi bayar di tempat</button>{/if}{#if allowed&&canChange}<button class="cl-btn secondary" disabled={busy} onclick={()=>confirmAction='cancelled'}>Batalkan reservasi</button><form class="cl-fields" onsubmit={(e)=>{e.preventDefault();confirmAction='reschedule';}}><label class="cl-field">Waktu baru (lokal)<input type="datetime-local" bind:value={reschedule} required step="300"></label><label class="cl-field">Zona waktu<select bind:value={offset}><option value="+07:00">WIB</option><option value="+08:00">WITA</option><option value="+09:00">WIT</option></select></label><button class="cl-btn secondary" type="submit" disabled={busy}>Ubah jadwal</button><small class="cl-muted">Kapster dan layanan tetap sama. Server memeriksa ketersediaan.</small></form>{/if}{#if operator&&booking.status==='confirmed'}<button class="cl-btn" disabled={busy} onclick={()=>confirmAction='checked_in'}>Check-in</button><button class="cl-btn secondary" disabled={busy} onclick={()=>confirmAction='no_show'}>Tandai tidak hadir</button>{:else if operator&&booking.status==='checked_in'}<button class="cl-btn" disabled={busy} onclick={()=>confirmAction='in_progress'}>Mulai layanan</button>{:else if operator&&booking.status==='in_progress'}<button class="cl-btn" disabled={busy} onclick={()=>confirmAction='completed'}>Selesaikan layanan</button>{/if}{#if confirmAction}<div class="cl-notice"><p>Konfirmasi tindakan ini? Perubahan diperiksa oleh server.</p><div class="cl-actions" style="margin-top:12px"><button class="cl-btn secondary" disabled={busy} onclick={()=>confirmAction=''}>Kembali</button><button class="cl-btn" disabled={busy} onclick={()=>mutate(confirmAction)}>Ya, lanjutkan</button></div></div>{/if}</div></aside></div>{/if}
