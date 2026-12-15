<script lang="ts">
    import { onMount } from 'svelte';
    import { api, errorText, tenantApi, queryPage } from '../api';
    import type { Page, Staff } from '../types';
    import Feedback from '../components/Feedback.svelte';
    import Pager from '../components/Pager.svelte';
    import Status from '../components/Status.svelte';
    let { slug }: {
        slug: string;
    } = $props();
    let data = $state<Page<Staff> | null>(null), busy = $state(true), error = $state(''), notice = $state(''), email = $state(''), confirm = $state<Staff | null>(null);
    const base = $derived(tenantApi(slug));
    async function load(n = 1) { busy = true; error = ''; try {
        data = await api<Page<Staff>>(queryPage(base + '/staff', n));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function invite(e: SubmitEvent) { e.preventDefault(); busy = true; error = ''; try {
        await api(base + '/invitations', 'POST', { email });
        notice = 'Undangan dibuat. Pemilik email dapat menerimanya di menu Undangan.';
        email = '';
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function change() { if (!confirm)
        return; busy = true; error = ''; try {
        await api(base + '/memberships/' + confirm.id, 'PATCH', { status: confirm.status === 'active' ? 'suspended' : 'active' });
        confirm = null;
        notice = 'Status membership diperbarui.';
        await load(data?.current_page || 1);
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<div class="cl-head"><div><h1>Tim & undangan.</h1><p>Undang kapster dengan email. Setelah undangan diterima, buat profil kapster.</p></div></div><Feedback {busy} {error} retry={()=>load()}/>{#if notice}<div class="cl-notice">{notice}</div>{/if}<form class="cl-panel cl-panel-body cl-fields" onsubmit={invite} style="margin-bottom:24px"><h2>Undang kapster</h2><label class="cl-field">Email<input type="email" bind:value={email} required></label><div><button class="cl-btn" disabled={busy}>Kirim undangan</button></div></form>{#if confirm}<div class="cl-notice">Ubah status membership #{confirm.id}?<div class="cl-actions"><button class="cl-btn" disabled={busy} onclick={change}>Konfirmasi</button><button class="cl-btn secondary" onclick={()=>confirm=null}>Batal</button></div></div>{/if}<section class="cl-panel"><div class="cl-panel-head"><h2>Membership</h2></div>{#if data}<div class="cl-table-wrap"><table class="cl-table"><thead><tr><th>ID</th><th>Pengguna</th><th>Role tenant</th><th>Status</th><th></th></tr></thead><tbody>{#each data.data as m (m.id)}<tr><td>#{m.id}</td><td>#{m.user_id}</td><td>{m.role}</td><td><Status value={m.status}/></td><td>{#if m.role==='barber'}<button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm=m}>{m.status==='active'?'Nonaktifkan':'Aktifkan'}</button>{/if}</td></tr>{/each}</tbody></table></div><Pager current={data.current_page} last={data.last_page} change={load} {busy}/>{/if}</section>
