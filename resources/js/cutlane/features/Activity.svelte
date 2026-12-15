<script lang="ts">
    import { onMount } from 'svelte';
    import { Link } from '@inertiajs/svelte';
    import { api, errorText, dateTime, money, tenantApi, queryPage, dayInZone } from '../api';
    import type { Page, Area } from '../types';
    import Feedback from '../components/Feedback.svelte';
    import Pager from '../components/Pager.svelte';
    import Status from '../components/Status.svelte';
    type Notice = {
        id: string;
        data: {
            event?: string;
            reference?: string;
            tenant?: string;
            status?: string;
        };
        created_at: string;
        read_at: string | null;
    };
    type Invite = {
        reference: string;
        name: string;
        slug: string;
        role: string;
        expires_at: string;
    };
    type Audit = {
        id: number;
        actor_id: number | null;
        action: string;
        subject_type: string;
        subject_id: string | number;
        created_at: string;
    };
    type Report = {
        timezone: string;
        currency: string;
        groups: {
            status: string;
            booking_count: number | string;
            quoted_minor: number | string;
        }[];
        note: string;
    };
    let { section, slug = '', area = 'shared' }: {
        section: string;
        slug?: string;
        area?: Area;
    } = $props();
    let notices = $state<Page<Notice> | null>(null), invites = $state<Page<Invite> | null>(null), audit = $state<Page<Audit> | null>(null), report = $state<Report | null>(null), busy = $state(true), error = $state(''), success = $state(''), from = $state(dayInZone('UTC')), to = $state(dayInZone('UTC'));
    async function load(n = 1) { busy = true; error = ''; try {
        if (section === 'notifications')
            notices = await api<Page<Notice>>(queryPage('/backend/notifications', n));
        else if (section === 'invitations')
            invites = await api<Page<Invite>>(queryPage('/backend/invitations', n));
        else if (section === 'audit')
            audit = await api<Page<Audit>>(queryPage(tenantApi(slug) + '/audit', n));
        else
            report = await api<Report>(tenantApi(slug) + '/reports/bookings?' + new URLSearchParams({ from, to }));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function read(id: string) { busy = true; error = ''; try {
        await api('/backend/notifications/' + encodeURIComponent(id) + '/read', 'PATCH');
        await load(notices?.current_page || 1);
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function accept(id: string) { busy = true; error = ''; try {
        await api('/backend/invitations/' + encodeURIComponent(id) + '/accept', 'POST');
        success = 'Undangan diterima. Buka workspace untuk melihat akses baru.';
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
<div class="cl-head"><div><h1>{section==='notifications'?'Notifikasi.':section==='invitations'?'Undangan.':section==='audit'?'Audit aktivitas.':'Laporan reservasi.'}</h1><p>{section==='reports'?'Nilai reservasi yang tercatat, bukan pendapatan terverifikasi. Rentang tanggal UTC, maksimal 93 hari.':'Aktivitas yang tersedia sesuai hak akses akun.'}</p></div></div><Feedback {busy} {error} retry={()=>load()}/>{#if success}<div class="cl-notice">{success} <Link class="cl-textlink" href="/workspace">Workspace →</Link></div>{/if}
{#if section==='reports'}<form class="cl-panel cl-panel-body cl-actions" onsubmit={(e)=>{e.preventDefault();void load();}} style="margin-bottom:24px"><label class="cl-field">Dari (UTC)<input type="date" bind:value={from} required></label><label class="cl-field">Sampai (UTC)<input type="date" min={from} bind:value={to} required></label><button class="cl-btn" disabled={busy}>Tampilkan laporan</button></form>{#if report}<div class="cl-metrics"><div class="cl-metric"><small>Jumlah reservasi</small><strong>{report.groups.reduce((a,g)=>a+Number(g.booking_count),0)}</strong></div><div class="cl-metric"><small>Nilai reservasi</small><strong>{money(report.groups.reduce((a,g)=>a+Number(g.quoted_minor),0))}</strong></div><div class="cl-metric"><small>Zona laporan</small><strong>UTC</strong></div></div><div class="cl-panel cl-panel-body">{#each report.groups as g (g.status)}<div class="cl-row"><Status value={g.status}/><span>{g.booking_count} reservasi</span><strong>{money(g.quoted_minor)}</strong></div>{:else}<p>Belum ada reservasi pada rentang ini.</p>{/each}</div>{/if}
{:else if notices}<section class="cl-panel"><div class="cl-panel-body">{#each notices.data as n (n.id)}<div class="cl-row"><div><strong>{n.data.event||'Aktivitas reservasi'}</strong><small>{dateTime(n.created_at)} WIB</small>{#if n.data.status}<Status value={n.data.status}/>{/if}</div><div class="cl-actions">{#if n.data.tenant&&n.data.reference}<Link class="cl-btn secondary small" href={`/customer/reservations/${encodeURIComponent(n.data.tenant)}/${encodeURIComponent(n.data.reference)}`}>Detail</Link>{/if}{#if !n.read_at}<button class="cl-btn secondary small" disabled={busy} onclick={()=>read(n.id)}>Tandai dibaca</button>{:else}<small>Dibaca</small>{/if}</div></div>{:else}<p>Belum ada notifikasi.</p>{/each}</div><Pager current={notices.current_page} last={notices.last_page} change={load} {busy}/></section>
{:else if invites}<section class="cl-panel"><div class="cl-panel-body">{#each invites.data as i (i.reference)}<div class="cl-row"><div><h3>{i.name}</h3><small>Role: {i.role} · Berakhir {dateTime(i.expires_at)} WIB</small></div><button class="cl-btn" disabled={busy} onclick={()=>accept(i.reference)}>Terima undangan</button></div>{:else}<p>Tidak ada undangan aktif.</p>{/each}</div><Pager current={invites.current_page} last={invites.last_page} change={load} {busy}/></section>
{:else if audit}<section class="cl-panel"><div class="cl-table-wrap"><table class="cl-table"><thead><tr><th>Waktu WIB</th><th>Aktor</th><th>Aktivitas</th><th>Subjek</th></tr></thead><tbody>{#each audit.data as a (a.id)}<tr><td>{dateTime(a.created_at)}</td><td>{a.actor_id??'Sistem'}</td><td>{a.action}</td><td>{a.subject_type} #{a.subject_id}</td></tr>{:else}<tr><td colspan="4">Belum ada log aktivitas.</td></tr>{/each}</tbody></table></div><Pager current={audit.current_page} last={audit.last_page} change={load} {busy}/></section>{/if}
