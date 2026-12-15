<script lang="ts">
    import { onMount } from 'svelte';
    import { api, errorText, tenantApi, queryPage, money, slugify } from '../api';
    import type { Branch, Barber, Service, Staff, Page } from '../types';
    import Status from '../components/Status.svelte';
    import Feedback from '../components/Feedback.svelte';
    import Pager from '../components/Pager.svelte';
    type Resource = Branch | Barber | Service;
    type Kind = 'branches' | 'barbers' | 'services';
    let { slug, kind }: {
        slug: string;
        kind: Kind;
    } = $props();
    const base = $derived(tenantApi(slug));
    let result = $state<Page<Resource> | null>(null), branches = $state<Branch[]>([]), members = $state<Staff[]>([]), busy = $state(true), error = $state(''), notice = $state(''), query = $state(''), editId = $state<number | null>(null), name = $state(''), code = $state(''), description = $state(''), address = $state(''), phone = $state(''), zone = $state('Asia/Jakarta'), price = $state(35000), duration = $state(30), branchId = $state<number | undefined>(), membershipId = $state<number | undefined>(), confirm = $state<Resource | null>(null);
    let title = $derived({ branches: 'Cabang', barbers: 'Kapster', services: 'Layanan' }[kind]);
    const nameOf = (r: Resource) => 'display_name' in r ? r.display_name : r.name;
    async function load(n = 1) { busy = true; error = ''; try {
        result = await api<Page<Resource>>(queryPage(base + '/manage/' + kind, n));
        if (kind === 'barbers') {
            const [b, m] = await Promise.all([api<Page<Branch>>(base + '/manage/branches'), api<Page<Staff>>(base + '/staff')]);
            branches = b.data.filter(x => x.is_active);
            members = m.data.filter(x => x.role === 'barber' && x.status === 'active');
        }
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    function edit(r?: Resource) { editId = r?.id ?? 0; name = r ? nameOf(r) : ''; code = r && 'slug' in r ? r.slug || '' : ''; description = r && 'description' in r ? r.description || '' : r && 'bio' in r ? r.bio || '' : ''; address = r && 'address' in r ? r.address || '' : ''; phone = r && 'phone' in r ? r.phone || '' : ''; zone = r && 'timezone' in r ? r.timezone : 'Asia/Jakarta'; price = r && 'price_minor' in r ? Number(r.price_minor) : 35000; duration = r && 'duration_minutes' in r ? r.duration_minutes : 30; branchId = branches[0]?.id; membershipId = members[0]?.id; error = ''; }
    async function submit(e: SubmitEvent) { e.preventDefault(); busy = true; error = ''; let body: Record<string, unknown> = kind === 'branches' ? { name, address: address || null, phone: phone || null } : kind === 'services' ? { name, description: description || null, price_minor: price, duration_minutes: duration } : { display_name: name, bio: description || null }; if (editId === 0) {
        if (kind !== 'barbers')
            body.slug = code;
        if (kind === 'branches')
            body.timezone = zone;
        if (kind === 'barbers') {
            body.branch_id = branchId;
            body.membership_id = membershipId;
        }
    } try {
        await api(base + '/' + kind + (editId ? '/' + editId : ''), editId ? 'PATCH' : 'POST', body);
        editId = null;
        notice = 'Perubahan disimpan.';
        await load(result?.current_page || 1);
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    async function toggle() { if (!confirm)
        return; busy = true; error = ''; try {
        await api(base + '/' + kind + '/' + confirm.id, 'PATCH', { is_active: !confirm.is_active });
        confirm = null;
        notice = 'Status diperbarui.';
        await load(result?.current_page || 1);
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<div class="cl-head"><div><h1>{title}.</h1><p>Kelola {title.toLowerCase()} milik tenant ini.</p></div><button class="cl-btn" disabled={busy} onclick={()=>edit()}>+ Tambah {title.toLowerCase()}</button></div>
<Feedback {busy} {error} retry={()=>load(result?.current_page||1)}/>{#if notice}<div class="cl-notice" role="status">{notice}</div>{/if}
{#if editId!==null}<form class="cl-panel cl-panel-body cl-fields" onsubmit={submit} style="margin-bottom:24px"><h2>{editId?'Edit':'Tambah'} {title.toLowerCase()}</h2><label class="cl-field">Nama<input required bind:value={name} maxlength="150" oninput={()=>{if(!editId)code=slugify(name);}}></label>{#if !editId&&kind!=='barbers'}<label class="cl-field">Slug<input required bind:value={code} pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="100"></label>{/if}{#if kind==='branches'}<label class="cl-field">Alamat<textarea bind:value={address} maxlength="500"></textarea></label><label class="cl-field">Telepon<input bind:value={phone} maxlength="32"></label>{#if !editId}<label class="cl-field">Zona waktu<select bind:value={zone}>{#each ['Asia/Jakarta','Asia/Pontianak','Asia/Makassar','Asia/Jayapura'] as z}<option value={z}>{z}</option>{/each}</select></label>{/if}{:else}<label class="cl-field">{kind==='barbers'?'Bio':'Deskripsi'}<textarea bind:value={description} maxlength="1000"></textarea></label>{/if}{#if kind==='services'}<div class="cl-fields two"><label class="cl-field">Harga (IDR)<input type="number" min="1" max="100000000" bind:value={price} required></label><label class="cl-field">Durasi (menit)<input type="number" min="5" max="480" bind:value={duration} required></label></div>{/if}{#if kind==='barbers'&&!editId}<label class="cl-field">Cabang aktif<select bind:value={branchId} required>{#each branches as b}<option value={b.id}>{b.name}</option>{/each}</select></label><label class="cl-field">Membership kapster<select bind:value={membershipId} required>{#each members as m}<option value={m.id}>Membership #{m.id} · pengguna #{m.user_id}</option>{/each}</select><small>Daftar cabang dan membership halaman pertama. Undang kapster melalui menu Tim.</small></label>{/if}<div class="cl-actions"><button class="cl-btn" type="submit" disabled={busy||(kind==='barbers'&&!editId&&(!branchId||!membershipId))}>Simpan</button><button class="cl-btn secondary" type="button" disabled={busy} onclick={()=>editId=null}>Batal</button></div></form>{/if}
{#if confirm}<div class="cl-notice"><p>{confirm.is_active?'Nonaktifkan':'Aktifkan'} {nameOf(confirm)}?</p><div class="cl-actions"><button class="cl-btn" disabled={busy} onclick={toggle}>Konfirmasi</button><button class="cl-btn secondary" disabled={busy} onclick={()=>confirm=null}>Batal</button></div></div>{/if}
<section class="cl-panel"><div class="cl-panel-head"><h2>Daftar {title.toLowerCase()}</h2><input aria-label="Cari" placeholder="Cari pada halaman ini" bind:value={query}></div>{#if result}<div class="cl-table-wrap"><table class="cl-table"><thead><tr><th>Nama</th><th>Detail</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{#each result.data.filter(r=>nameOf(r).toLowerCase().includes(query.toLowerCase())) as r (r.id)}<tr><td><strong>{nameOf(r)}</strong><small>#{r.id}</small></td><td>{#if 'price_minor' in r}{money(r.price_minor)} · {r.duration_minutes} menit{:else if 'address' in r}{r.address||'Alamat belum tersedia'}<small>{r.timezone}</small>{:else}Cabang #{r.branch_id}{/if}</td><td><Status value={r.is_active?'active':'suspended'}/></td><td><div class="cl-actions"><button class="cl-btn secondary small" disabled={busy} onclick={()=>edit(r)}>Edit</button><button class="cl-btn secondary small" disabled={busy} onclick={()=>confirm=r}>{r.is_active?'Nonaktifkan':'Aktifkan'}</button></div></td></tr>{:else}<tr><td colspan="4">Belum ada data pada halaman ini.</td></tr>{/each}</tbody></table></div><Pager current={result.current_page} last={result.last_page} change={load} {busy}/>{/if}</section>
