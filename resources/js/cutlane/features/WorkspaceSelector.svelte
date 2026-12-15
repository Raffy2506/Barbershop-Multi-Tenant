<script lang="ts">
    import { onMount } from 'svelte';
    import { Link } from '@inertiajs/svelte';
    import { api, errorText, queryPage } from '../api';
    import { urls } from '../urls';
    import type { Me } from '../types';
    import Feedback from '../components/Feedback.svelte';
    import Pager from '../components/Pager.svelte';
    let me = $state<Me | null>(null), busy = $state(true), error = $state('');
    async function load(n = 1) { busy = true; error = ''; try {
        me = await api<Me>(queryPage('/backend/me', n));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<div class="cl-head"><div><h1>Workspace Cutlane.</h1><p>Pilih peran dan bisnis yang terhubung ke akunmu. Akses diperiksa oleh server.</p></div><Link href="/invitations" class="cl-btn secondary">Undangan →</Link></div><Feedback {busy} {error} retry={()=>load()}/>{#if me}<div class="cl-catalog-grid">{#if me.user.platform_role==='admin'}<article class="cl-ticket"><p>Administrator platform</p><h2>Cutlane Admin</h2><Link class="cl-btn" href="/admin">Buka dashboard →</Link></article>{:else}<article class="cl-ticket"><p>Workspace pelanggan</p><h2>Reservasi saya.</h2><Link class="cl-btn" href="/customer">Buka dashboard →</Link></article>{/if}{#each me.memberships.data as m (m.slug)}<article class="cl-panel cl-panel-body cl-flow"><p class="cl-muted">{m.role==='partner'?'Mitra':'Kapster'}</p><h2>{m.name}</h2><Link class="cl-btn" href={urls.area(m.role,'overview',m.slug)}>Buka workspace →</Link></article>{/each}</div><Pager current={me.memberships.current_page} last={me.memberships.last_page} change={load} {busy}/>{/if}
