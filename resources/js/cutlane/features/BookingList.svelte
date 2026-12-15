<script lang="ts">
    import { onMount } from 'svelte';
    import { Link } from '@inertiajs/svelte';
    import { api, errorText, money, dateTime, tenantApi, queryPage, instant } from '../api';
    import { urls } from '../urls';
    import type { Area, Booking, Page } from '../types';
    import Status from '../components/Status.svelte';
    import Pager from '../components/Pager.svelte';
    import Feedback from '../components/Feedback.svelte';
    let { area, slug = '', barberIds = [], overview = false }: {
        area: Area;
        slug?: string;
        barberIds?: number[];
        overview?: boolean;
    } = $props();
    let result = $state<Page<Booking> | null>(null), busy = $state(true), error = $state(''), filter = $state(''), date = $state('');
    let rows = $derived((result?.data || []).filter(r => (area !== 'barber' || barberIds.includes(r.barber_profile_id ?? -1)) && (!filter || r.status === filter) && (!date || new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(instant(r.starts_at)) === date)));
    async function load(n = 1) { busy = true; error = ''; try {
        result = await api<Page<Booking>>(queryPage(area === 'customer' ? '/backend/me/bookings' : tenantApi(slug) + '/bookings', n));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
{#if !overview}<div class="cl-head"><div><h1>{area==='customer'?'Reservasi saya.':area==='barber'?'Agenda saya.':'Reservasi tenant.'}</h1><p>Waktu ditampilkan dalam WIB. Status pembayaran online belum tersedia.</p></div>{#if area==='customer'}<Link class="cl-btn" href="/barbershops">Pesan jadwal ↗</Link>{/if}</div>{/if}
{#if overview&&result&&!busy&&!error}<div class="cl-metrics"><div class="cl-metric"><small>Reservasi pada halaman ini</small><strong>{rows.length}</strong></div><div class="cl-metric"><small>Menunggu</small><strong>{rows.filter(r=>r.status==='pending').length}</strong></div><div class="cl-metric"><small>Dikonfirmasi / berlangsung</small><strong>{rows.filter(r=>['confirmed','checked_in','in_progress'].includes(r.status)).length}</strong></div></div>{/if}
{#if overview&&result&&!busy&&!error}<section class="cl-ops-breakdown"><div class="cl-ops-insight"><h2>{area==='barber'?'Agenda berikutnya':'Reservasi berikutnya'}</h2><p class="cl-muted">Jadwal mendatang pada halaman yang dimuat.</p>{#each rows.filter(r=>['pending','confirmed','checked_in','in_progress'].includes(r.status)&&instant(r.ends_at)>new Date()).sort((a,b)=>instant(a.starts_at).getTime()-instant(b.starts_at).getTime()).slice(0,3) as r (r.reference)}<div class="cl-row"><div><strong>{dateTime(r.starts_at)} WIB</strong><small>{r.reference.slice(0,8)}</small></div><Link class="cl-textlink" href={urls.detail(area,r.tenant||slug,r.reference)}>Detail ↗</Link></div>{:else}<p class="cl-muted">Tidak ada agenda mendatang pada halaman ini.</p>{/each}</div><div class="cl-ops-insight"><h2>Status reservasi</h2><p class="cl-muted">Distribusi pada halaman aktif.</p>{#each [{key:'pending',label:'Menunggu'},{key:'confirmed',label:'Dikonfirmasi'},{key:'in_progress',label:'Diproses'},{key:'completed',label:'Selesai'}] as state}<div class="cl-status-distribution"><span>{state.label}</span><div class="cl-bar-segments"><span style:width={`${rows.length?rows.filter(r=>r.status===state.key).length/rows.length*100:0}%`}></span></div><strong>{rows.filter(r=>r.status===state.key).length}</strong></div>{/each}</div></section>{/if}
<section class="cl-panel"><div class="cl-panel-head"><h2>{overview?'Reservasi terbaru':'Daftar reservasi'}</h2><button class="cl-btn secondary small" disabled={busy} onclick={()=>load(result?.current_page||1)}>Muat ulang</button></div><div class="cl-panel-body cl-actions"><select bind:value={filter} aria-label="Filter status"><option value="">Semua status</option>{#each ['pending','confirmed','checked_in','in_progress','completed','cancelled','expired','no_show'] as s}<option value={s}>{({pending:'Menunggu',confirmed:'Dikonfirmasi',checked_in:'Hadir',in_progress:'Diproses',completed:'Selesai',cancelled:'Dibatalkan',expired:'Kedaluwarsa',no_show:'Tidak hadir'})[s as 'pending']}</option>{/each}</select><label>Filter tanggal WIB <input type="date" bind:value={date}></label><small class="cl-muted">Filter halaman aktif.</small></div><Feedback {busy} {error} retry={()=>load()} empty={!rows.length}/>{#if !busy&&!error&&rows.length}<div class="cl-table-wrap"><table class="cl-table"><thead><tr><th>Referensi</th><th>{area==='customer'?'Barbershop':'Kapster'}</th><th>Jadwal (WIB)</th><th>Nilai reservasi</th><th>Status</th><th></th></tr></thead><tbody>{#each rows as r (r.reference)}<tr><td class="cl-mono" title={r.reference}>{r.reference.slice(0,8)}</td><td>{area==='customer'?r.tenant:`#${r.barber_profile_id}`}</td><td>{dateTime(r.starts_at)}<small>{dateTime(r.ends_at)}</small></td><td>{money(r.total_minor)}</td><td><Status value={r.status}/></td><td><Link class="cl-btn secondary small" href={urls.detail(area,r.tenant||slug,r.reference)}>Detail ↗</Link></td></tr>{/each}</tbody></table></div>{/if}{#if result}<Pager current={result.current_page} last={result.last_page} change={load} {busy}/>{/if}</section>
