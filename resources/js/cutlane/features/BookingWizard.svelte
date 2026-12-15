<script lang="ts">
    import { onMount } from 'svelte';
    import { Link, router } from '@inertiajs/svelte';
    import { api, errorText, tenantApi, money, dayInZone, uuid, dateTime, instant } from '../api';
    import { urls } from '../urls';
    import type { Catalog, Service, Barber, Page, Availability, Booking } from '../types';
    import Feedback from '../components/Feedback.svelte';
    let { slug, payAtVenue, qrisEnabled = false }: {
        slug: string;
        payAtVenue: boolean;
        qrisEnabled?: boolean;
    } = $props();
    const base = $derived(tenantApi(slug));
    let catalog = $state<Catalog | null>(null), chosen = $state<number[]>([]), branchId = $state<number | undefined>(), barber = $state<Barber | null>(null), eligible = $state<Barber[]>([]), step = $state(0), date = $state(''), slot = $state(''), quote = $state<Availability | null>(null), notes = $state(''), busy = $state(true), error = $state(''), requestKey = $state(''), attemptBody = $state(''), servicePage = $state(1), branchPage = $state(1), barberPage = $state(1);
    let alive = true;
    let selection = $state<Service[]>([]);
    let zone = $derived(catalog?.branches.data.find(b => b.id === branchId)?.timezone || 'Asia/Jakarta');
    let total = $derived(selection.reduce((a, s) => a + Number(s.price_minor), 0));
    let duration = $derived(selection.reduce((a, s) => a + s.duration_minutes, 0));
    let valid = $derived(step === 0 ? chosen.length > 0 && chosen.length <= 8 && duration <= 480 && total <= 100000000 : step === 1 ? !!barber : step === 2 ? !!slot && !!quote : !!slot && !!barber);
    async function load() { busy = true; error = ''; try {
        catalog = await api<Catalog>(base + '/catalog?' + new URLSearchParams({ services_page: String(servicePage), branches_page: String(branchPage), barbers_page: String(barberPage) }));
        if (!branchId)
            branchId = catalog.branches.data[0]?.id;
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    function resetSlot() { quote = null; slot = ''; requestKey = ''; attemptBody = ''; }
    function toggle(s: Service) { if (busy)
        return; if (chosen.includes(s.id)) {
        chosen = chosen.filter(id => id !== s.id);
        selection = selection.filter(x => x.id !== s.id);
    }
    else if (chosen.length < 8) {
        chosen = [...chosen, s.id];
        selection = [...selection, s];
    } barber = null; resetSlot(); }
    function findBarbers() { error = ''; barber = null; resetSlot(); eligible = (catalog?.barbers.data || []).filter(b => b.branch_id === branchId); }
    async function chooseBarber(candidate: Barber) { busy = true; error = ''; barber = null; resetSlot(); try {
        const result = await api<{
            services: Page<Service>;
        }>(`${base}/barbers/${candidate.id}/catalog`);
        const ids = new Set(result.services.data.map(s => s.id));
        for (let n = 2; !chosen.every(id => ids.has(id)) && n <= result.services.last_page; n++) {
            if (!alive)
                return;
            const response = await api<{
                services: Page<Service>;
            }>(`${base}/barbers/${candidate.id}/catalog?page=${n}`);
            response.services.data.forEach(s => ids.add(s.id));
        }
        if (!chosen.every(id => ids.has(id))) {
            error = 'Kapster ini tidak menguasai seluruh layanan terpilih. Pilih kapster lain atau ubah layanan.';
            return;
        }
        barber = candidate;
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function availability() { if (!barber || !date)
        return; busy = true; error = ''; resetSlot(); try {
        const qs = new URLSearchParams({ date });
        chosen.forEach(id => qs.append('service_ids[]', String(id)));
        quote = await api<Availability>(`${base}/barbers/${barber.id}/availability?${qs}`);
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function next() { if (!valid || busy)
        return; error = ''; if (step === 0) {
        step = 1;
        await findBarbers();
    }
    else if (step === 1) {
        step = 2;
        date = dayInZone(zone);
        await availability();
    }
    else if (step === 2) {
        step = 3;
    }
    else {
        const body = { barber_id: barber!.id, service_ids: [...chosen].sort((a, b) => a - b), starts_at: slot, notes: notes.trim() || null };
        const serialized = JSON.stringify(body);
        if (!requestKey || attemptBody !== serialized) {
            requestKey = uuid();
            attemptBody = serialized;
        }
        busy = true;
        try {
            const result = await api<{
                data: Booking;
            }>(base + '/bookings', 'POST', { ...body, request_key: requestKey });
            router.visit(urls.detail('customer', slug, result.data.reference));
        }
        catch (e) {
            error = errorText(e);
        }
        finally {
            busy = false;
        }
    } }
    function back() { if (busy || step === 0)
        return; step--; error = ''; if (step === 1) {
        resetSlot();
    } }
    onMount(() => { void load(); return () => { alive = false; }; });
</script>
<div class="cl-head"><div><h1>Reservasi baru.</h1><p>{catalog?.tenant.name||slug} · Pilih layanan, kapster dan jadwal.</p></div><Link href={urls.shop(slug)} class="cl-textlink">← Detail barbershop</Link></div>
<div class="cl-steps">{#each ['Layanan','Kapster','Jadwal','Konfirmasi'] as label,i}<div class:on={i<=step} aria-current={i===step?'step':undefined}>0{i+1} / {label}</div>{/each}</div>
{#if !catalog}<Feedback {busy} {error} retry={load}/>{:else}
<div class="cl-grid"><section class="cl-panel"><div class="cl-panel-body cl-flow">
{#if step===0}<h2>Pilih layanan.</h2><p class="cl-muted">Maksimal 8 layanan, total durasi 480 menit.</p>{#each catalog.services.data as service (service.id)}<button type="button" class="cl-option" class:selected={chosen.includes(service.id)} aria-pressed={chosen.includes(service.id)} disabled={busy||(!chosen.includes(service.id)&&chosen.length>=8)} onclick={()=>toggle(service)}><span><strong>{service.name}</strong><small>{service.duration_minutes} menit</small></span><strong>{money(service.price_minor)} {chosen.includes(service.id)?'✓':'+'}</strong></button>{:else}<p>Belum ada layanan aktif.</p>{/each}<div class="cl-actions"><button class="cl-btn secondary small" disabled={busy||servicePage<=1} onclick={()=>{servicePage--;void load();}}>←</button><span>{servicePage} / {catalog.services.last_page}</span><button class="cl-btn secondary small" disabled={busy||servicePage>=catalog.services.last_page} onclick={()=>{servicePage++;void load();}}>→</button></div>
{:else if step===1}<h2>Pilih cabang dan kapster.</h2><label class="cl-field">Cabang<select value={branchId} disabled={busy} onchange={(e)=>{branchId=Number(e.currentTarget.value);void findBarbers();}}>{#each catalog.branches.data as b}<option value={b.id}>{b.name}</option>{/each}</select></label><div class="cl-actions"><button class="cl-btn secondary small" disabled={busy||branchPage<=1} onclick={async()=>{branchPage--;branchId=undefined;await load();await findBarbers();}}>Cabang sebelumnya</button><button class="cl-btn secondary small" disabled={busy||branchPage>=catalog.branches.last_page} onclick={async()=>{branchPage++;branchId=undefined;await load();await findBarbers();}}>Cabang berikutnya</button></div><p class="cl-muted">Pilih kapster untuk memeriksa apakah seluruh layanan terpilih tersedia.</p>{#each eligible as b (b.id)}<button class="cl-option" class:selected={barber?.id===b.id} aria-pressed={barber?.id===b.id} disabled={busy} onclick={()=>chooseBarber(b)}><span><strong>{b.display_name}</strong><small>{b.bio||'Kapster'}</small></span>{barber?.id===b.id?'✓':'→'}</button>{:else}{#if !busy&&!error}<p>Belum ada kapster di cabang ini pada halaman aktif. Coba cabang atau halaman lain.</p>{/if}{/each}<div class="cl-actions"><button class="cl-btn secondary small" disabled={busy||barberPage<=1} onclick={async()=>{barberPage--;await load();await findBarbers();}}>← Kapster</button><span>{barberPage} / {catalog.barbers.last_page}</span><button class="cl-btn secondary small" disabled={busy||barberPage>=catalog.barbers.last_page} onclick={async()=>{barberPage++;await load();await findBarbers();}}>Kapster →</button></div>
{:else if step===2}<h2>Pilih jadwal.</h2><label class="cl-field">Tanggal ({zone})<input type="date" bind:value={date} min={dayInZone(zone)} disabled={busy} onchange={()=>void availability()}></label><button class="cl-btn secondary" disabled={busy||!date} onclick={availability}>Cek slot tersedia</button>{#if quote}<p class="cl-muted">{quote.duration_minutes} menit · {quote.timezone}. Slot belum ditahan.</p><div class="cl-slots">{#each quote.slots as t (t)}<button class="cl-slot" class:selected={slot===t} aria-pressed={slot===t} onclick={()=>{if(slot!==t){slot=t;requestKey='';attemptBody='';}}}>{new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',timeZone:quote.timezone}).format(instant(t))}</button>{:else}<p>Tidak ada slot tersedia pada tanggal ini.</p>{/each}</div>{/if}
{:else}<h2>Konfirmasi reservasi.</h2><div class="cl-notice">{qrisEnabled?'Lanjutkan ke pembayaran QRIS setelah reservasi dibuat.':payAtVenue?'Bayar di tempat setelah mitra mengonfirmasi.':'Pembayaran online belum tersedia. Reservasi hanya ditahan sementara.'}</div><p>Slot ditahan sementara selama 15 menit setelah reservasi berhasil dibuat. Harga dan jadwal divalidasi kembali oleh server.</p><label class="cl-field">Catatan (opsional)<textarea bind:value={notes} maxlength="1000" rows="3" disabled={busy}></textarea></label>{/if}
<Feedback {busy} {error}/><div class="cl-actions" style="justify-content:space-between"><button class="cl-btn secondary" disabled={busy||step===0} onclick={back}>← Kembali</button><button class="cl-btn" disabled={busy||!valid} onclick={next}>{step===3?(qrisEnabled?'Lanjut ke pembayaran':'Buat reservasi'):'Lanjutkan'} →</button></div></div></section>
<aside class="cl-panel cl-summary"><div class="cl-panel-head"><h2>Ringkasan</h2></div><div class="cl-panel-body"><h3>{catalog.tenant.name}</h3>{#each selection as s}<div class="cl-row"><span>{s.name}<small>{s.duration_minutes} menit</small></span><strong>{money(s.price_minor)}</strong></div>{:else}<p class="cl-muted">Belum memilih layanan.</p>{/each}<div class="cl-row"><span>Kapster</span><strong>{barber?.display_name||'Belum dipilih'}</strong></div><div class="cl-row"><span>Jadwal</span><strong>{slot?dateTime(slot,zone):'Belum dipilih'}</strong></div><div class="cl-row"><span>Estimasi · {quote?.duration_minutes??duration} menit</span><h2>{money(quote?.total_minor??total)}</h2></div><small class="cl-muted">{quote?'Estimasi dari server. Harga final pada reservasi.':'Estimasi berdasarkan katalog.'}</small></div></aside></div>{/if}
