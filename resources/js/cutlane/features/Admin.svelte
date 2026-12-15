<script lang="ts">
    import { onMount } from 'svelte';
    import { Link } from '@inertiajs/svelte';
    import { api, errorText, queryPage, slugify } from '../api';
    import type { Page, Tenant, Person } from '../types';
    import Status from '../components/Status.svelte';
    import Pager from '../components/Pager.svelte';
    import Feedback from '../components/Feedback.svelte';
    let { section }: {
        section: string;
    } = $props();
    let tenants = $state<Page<Tenant> | null>(null), users = $state<Page<Person> | null>(null), busy = $state(true), error = $state(''), notice = $state(''), query = $state(''), creating = $state(false), name = $state(''), slug = $state(''), email = $state(''), confirm = $state<{
        path: string;
        body: unknown;
        label: string;
    } | null>(null);
    let pageNum = $state(1);
    async function load(n = 1) { busy = true; error = ''; pageNum = n; try {
        if (section === 'overview') {
            [tenants, users] = await Promise.all([api<Page<Tenant>>('/backend/admin/tenants'), api<Page<Person>>('/backend/admin/users')]);
        }
        else if (section === 'tenants')
            tenants = await api<Page<Tenant>>(queryPage('/backend/admin/tenants', n));
        else
            users = await api<Page<Person>>(queryPage('/backend/admin/users', n));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function create(e: SubmitEvent) { e.preventDefault(); busy = true; error = ''; try {
        await api('/backend/tenants', 'POST', { name, slug, partner_email: email });
        notice = 'Tenant dibuat. Partner dapat menerima undangan melalui akun yang sesuai.';
        creating = false;
        name = '';
        slug = '';
        email = '';
        await load();
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function apply() { if (!confirm)
        return; busy = true; error = ''; try {
        await api(confirm.path, 'PATCH', confirm.body);
        confirm = null;
        notice = 'Status diperbarui.';
        await load(pageNum);
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<div class="cl-head"><div><h1>{section==='overview'?'Dashboard platform.':section==='tenants'?'Mitra barbershop.':'Pengguna.'}</h1><p>Kelola platform Cutlane. Hak akses dan status diperiksa di server.</p></div>{#if section==='tenants'}<button class="cl-btn" onclick={()=>creating=!creating}>+ Buat tenant</button>{/if}</div>
<Feedback {busy} {error} retry={()=>load(pageNum)}/>{#if notice}<div class="cl-notice" role="status">{notice}</div>{/if}
{#if creating}<form class="cl-panel cl-panel-body cl-fields" onsubmit={create} style="margin-bottom:24px"><h2>Tenant baru</h2><label class="cl-field">Nama bisnis<input bind:value={name} required maxlength="150" oninput={()=>slug=slugify(name)}></label><label class="cl-field">Slug unik<input bind:value={slug} required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="100"></label><label class="cl-field">Email partner<input type="email" bind:value={email} required></label><div class="cl-actions"><button class="cl-btn" disabled={busy} type="submit">Buat dan undang partner</button><button class="cl-btn secondary" type="button" onclick={()=>creating=false}>Batal</button></div></form>{/if}
{#if confirm}<div class="cl-notice"><p>{confirm.label}?</p><div class="cl-actions"><button class="cl-btn" disabled={busy} onclick={apply}>Konfirmasi</button><button class="cl-btn secondary" disabled={busy} onclick={()=>confirm=null}>Batal</button></div></div>{/if}
{#if section==='overview'&&tenants&&users}<div class="cl-metrics"><div class="cl-metric"><small>Tenant terdaftar</small><strong>{tenants.total}</strong><Link class="cl-textlink" href="/admin/tenants">Kelola tenant →</Link></div><div class="cl-metric"><small>Pengguna terdaftar</small><strong>{users.total}</strong><Link class="cl-textlink" href="/admin/users">Kelola pengguna →</Link></div><div class="cl-metric"><small>Pembayaran online</small><strong style="font-size:24px">Belum aktif</strong><small>DOKU QRIS belum diintegrasikan.</small></div></div>{/if}
{#if section==='overview'&&tenants&&users&&!busy&&!error}<section class="cl-ops-breakdown"><div class="cl-ops-insight"><div><h2>Status tenant</h2><p class="cl-muted">Komposisi pada halaman tenant yang dimuat.</p></div><div class="cl-bar-segments" aria-hidden="true"><span style:width={`${tenants.data.length?tenants.data.filter(t=>t.status==='active').length/tenants.data.length*100:0}%`}></span></div><div class="cl-row"><span>Aktif</span><strong>{tenants.data.filter(t=>t.status==='active').length}</strong></div><div class="cl-row"><span>Status lainnya</span><strong>{tenants.data.filter(t=>t.status!=='active').length}</strong></div></div><div class="cl-ops-insight"><div><h2>Status pengguna</h2><p class="cl-muted">Komposisi pada halaman pengguna yang dimuat.</p></div><div class="cl-bar-segments" aria-hidden="true"><span style:width={`${users.data.length?users.data.filter(u=>!u.is_suspended).length/users.data.length*100:0}%`}></span></div><div class="cl-row"><span>Tidak ditangguhkan</span><strong>{users.data.filter(u=>!u.is_suspended).length}</strong></div><div class="cl-row"><span>Ditangguhkan</span><strong>{users.data.filter(u=>u.is_suspended).length}</strong></div></div></section>{/if}
{#if section!=='overview'}<div class="cl-panel-body cl-actions"><input placeholder="Cari pada halaman ini" aria-label="Cari" bind:value={query}></div>{/if}
{#if tenants&&section!=='users'}<section class="cl-panel" style="margin-bottom:24px"><div class="cl-panel-head"><h2>{section==='overview'?'Tenant terbaru':'Daftar tenant'}</h2></div><div class="cl-table-wrap"><table class="cl-table"><thead><tr><th>Nama</th><th>Slug</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{#each (section==='overview'?tenants.data.slice(0,5):tenants.data.filter(t=>[t.name,t.slug].join(' ').toLowerCase().includes(query.toLowerCase()))) as t (t.slug)}<tr><td><strong>{t.name}</strong></td><td>{t.slug}</td><td><Status value={t.status||'active'}/></td><td>{#if t.status==='active'}<Link class="cl-btn secondary small" href={'/partner/'+encodeURIComponent(t.slug)}>Workspace ↗</Link> {/if}{#if section!=='overview'}<button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm={path:'/backend/admin/tenants/'+encodeURIComponent(t.slug)+'/status',body:{status:t.status==='active'?'suspended':'active'},label:t.status==='active'?'Nonaktifkan tenant '+t.name:'Aktifkan tenant '+t.name}}>{t.status==='active'?'Nonaktifkan':'Aktifkan'}</button>{/if}</td></tr>{:else}<tr><td colspan="4">Belum ada tenant pada halaman ini.</td></tr>{/each}</tbody></table></div>{#if section==='tenants'}<Pager current={tenants.current_page} last={tenants.last_page} change={load} {busy}/>{/if}</section>{/if}
{#if users&&section!=='tenants'}<section class="cl-panel"><div class="cl-panel-head"><h2>{section==='overview'?'Pengguna terbaru':'Daftar pengguna'}</h2></div><div class="cl-table-wrap"><table class="cl-table"><thead><tr><th>Nama</th><th>Email</th><th>Role platform</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{#each (section==='overview'?users.data.slice(0,5):users.data.filter(u=>[u.name,u.email].join(' ').toLowerCase().includes(query.toLowerCase()))) as u (u.id)}<tr><td>{u.name}</td><td>{u.email}</td><td>{u.platform_role}</td><td><Status value={u.is_suspended?'suspended':'active'}/><small>{u.email_verified_at?'Email terverifikasi':'Belum terverifikasi'}</small></td><td>{#if section==='users'&&u.platform_role!=='admin'}<button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm={path:`/backend/admin/users/${u.id}/status`,body:{is_suspended:!u.is_suspended},label:(u.is_suspended?'Aktifkan ':'Nonaktifkan ')+u.name}}>{u.is_suspended?'Aktifkan':'Nonaktifkan'}</button>{/if}</td></tr>{:else}<tr><td colspan="5">Belum ada pengguna pada halaman ini.</td></tr>{/each}</tbody></table></div>{#if section==='users'}<Pager current={users.current_page} last={users.last_page} change={load} {busy}/>{/if}</section>{/if}
