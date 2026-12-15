<script lang="ts">
    import { onMount } from 'svelte';
    import { api, errorText, tenantApi, dateTime } from '../api';
    import type { Barber, Service, Page, Hours } from '../types';
    import Feedback from '../components/Feedback.svelte';
    import Pager from '../components/Pager.svelte';
    let { slug, barberIds = [], manager }: {
        slug: string;
        barberIds?: number[];
        manager: boolean;
    } = $props();
    const base = $derived(tenantApi(slug));
    let barbers = $state<Page<Barber> | null>(null), services = $state<Service[]>([]), selected = $state<number | undefined>(), hours = $state<Hours | null>(null), busy = $state(true), error = $state(''), notice = $state(''), weekday = $state(1), start = $state('09:00'), end = $state('17:00'), service = $state<number | undefined>(), offStart = $state(''), offEnd = $state(''), offset = $state('+07:00'), pages = $state({ hours_page: 1, off_page: 1, services_page: 1 }), confirm = $state<string | null>(null);
    const labels = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    async function loadHours() { if (!selected) {
        hours = null;
        busy = false;
        return;
    } busy = true; error = ''; try {
        hours = await api<Hours>(`${base}/barbers/${selected}/hours?` + new URLSearchParams(Object.entries(pages).map(([k, v]) => [k, String(v)])));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function load(n = 1) { busy = true; error = ''; try {
        if (manager) {
            [barbers] = await Promise.all([api<Page<Barber>>(`${base}/manage/barbers?page=${n}`), api<Page<Service>>(`${base}/manage/services`).then(p => { services = p.data.filter(s => s.is_active); service = services[0]?.id; })]);
            selected = barbers.data[0]?.id;
        }
        else
            selected = barberIds[0];
        await loadHours();
    }
    catch (e) {
        error = errorText(e);
        busy = false;
    } }
    function choose(id: number) { selected = id; pages = { hours_page: 1, off_page: 1, services_page: 1 }; void loadHours(); }
    async function mutate(kind: string, body?: unknown, method = 'POST') { if (!selected)
        return; busy = true; error = ''; try {
        await api(`${base}/barbers/${selected}/${kind}`, method, body);
        confirm = null;
        notice = 'Jadwal atau layanan diperbarui.';
        await loadHours();
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<div class="cl-head"><div><h1>{manager?'Jadwal & keahlian.':'Jam kerja saya.'}</h1><p>Jadwal mingguan, waktu libur, dan layanan yang terkait dengan profil kapster.</p></div></div><Feedback {busy} {error} retry={()=>load()}/>{#if notice}<div class="cl-notice">{notice}</div>{/if}<div class="cl-panel-body cl-actions"><label>Profil kapster <select value={selected} disabled={busy} onchange={(e)=>choose(Number(e.currentTarget.value))}>{#if manager}{#each barbers?.data||[] as b}<option value={b.id}>{b.display_name} (#{b.id})</option>{/each}{:else}{#each barberIds as id}<option value={id}>Profil #{id}</option>{/each}{/if}</select></label></div>{#if barbers}<Pager current={barbers.current_page} last={barbers.last_page} change={load} {busy}/>{/if}
{#if hours&&selected}<div class="cl-grid"><section class="cl-panel"><div class="cl-panel-head"><h2>Jam mingguan</h2></div><div class="cl-panel-body">{#each hours.weekly_hours.data as h (h.id)}<div class="cl-row"><span><strong>{labels[h.weekday-1]}</strong><small>{h.starts_at} – {h.ends_at} (lokal)</small></span>{#if manager}<button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm='schedules/'+h.id}>Hapus</button>{/if}</div>{:else}<p class="cl-muted">Belum ada jam kerja.</p>{/each}</div><Pager current={hours.weekly_hours.current_page} last={hours.weekly_hours.last_page} change={(n)=>{pages.hours_page=n;void loadHours();}} {busy}/>{#if manager}<form class="cl-panel-body cl-fields" onsubmit={(e)=>{e.preventDefault();void mutate('schedules',{weekday,starts_at:start,ends_at:end});}}><h3>Tambah jam kerja</h3><label class="cl-field">Hari<select bind:value={weekday}>{#each labels as label,i}<option value={i+1}>{label}</option>{/each}</select></label><div class="cl-fields two"><label class="cl-field">Mulai<input type="time" bind:value={start} required></label><label class="cl-field">Selesai<input type="time" bind:value={end} required></label></div><button class="cl-btn" disabled={busy}>Tambah jadwal</button></form>{/if}</section><section class="cl-panel"><div class="cl-panel-head"><h2>Layanan kapster</h2></div><div class="cl-panel-body">{#each hours.services.data as s (s.id)}<div class="cl-row"><span>{services.find(x=>x.id===s.service_id)?.name||'Layanan #'+s.service_id}</span>{#if manager}<button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm='services/'+s.service_id}>Lepas</button>{/if}</div>{:else}<p>Belum ada layanan terkait.</p>{/each}</div><Pager current={hours.services.current_page} last={hours.services.last_page} change={(n)=>{pages.services_page=n;void loadHours();}} {busy}/>{#if manager}<form class="cl-panel-body cl-fields" onsubmit={(e)=>{e.preventDefault();void mutate('services',{service_id:service});}}><label class="cl-field">Layanan aktif<select bind:value={service} required>{#each services as s}<option value={s.id}>{s.name}</option>{/each}</select><small>Halaman pertama layanan aktif.</small></label><button class="cl-btn" disabled={busy||!service}>Hubungkan layanan</button></form>{/if}</section></div><section class="cl-panel" style="margin-top:24px"><div class="cl-panel-head"><h2>Waktu libur</h2></div><div class="cl-panel-body">{#each hours.time_off.data as h (h.id)}<div class="cl-row"><span>{dateTime(h.starts_at)} – {dateTime(h.ends_at)} WIB</span>{#if manager}<button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm='time-off/'+h.id}>Hapus</button>{/if}</div>{:else}<p>Belum ada waktu libur mendatang.</p>{/each}</div><Pager current={hours.time_off.current_page} last={hours.time_off.last_page} change={(n)=>{pages.off_page=n;void loadHours();}} {busy}/>{#if manager}<form class="cl-panel-body cl-fields" onsubmit={(e)=>{e.preventDefault();void mutate('time-off',{starts_at:offStart+':00'+offset,ends_at:offEnd+':00'+offset});}}><div class="cl-fields two"><label class="cl-field">Mulai<input type="datetime-local" bind:value={offStart} required></label><label class="cl-field">Selesai<input type="datetime-local" bind:value={offEnd} required></label></div><label class="cl-field">Zona waktu<select bind:value={offset}><option value="+07:00">WIB</option><option value="+08:00">WITA</option><option value="+09:00">WIT</option></select></label><button class="cl-btn" disabled={busy}>Tambah waktu libur</button></form>{/if}</section>{/if}{#if confirm}<div class="cl-notice">Hapus pengaturan ini? Server akan menolak jika bertentangan dengan reservasi.<div class="cl-actions"><button class="cl-btn" disabled={busy} onclick={()=>{if(confirm)void mutate(confirm,undefined,'DELETE');}}>Konfirmasi</button><button class="cl-btn secondary" disabled={busy} onclick={()=>confirm=null}>Batal</button></div></div>{/if}
