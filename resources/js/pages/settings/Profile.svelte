<script lang="ts">
    import { Form, page, Link } from '@inertiajs/svelte';
    import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
    import AppHead from '@/components/AppHead.svelte';
    import DeleteUser from '@/components/DeleteUser.svelte';
    import InputError from '@/components/InputError.svelte';
    import { send } from '@/routes/verification';
    const user = $derived(page.props.auth.user);
    const verified = $derived(Boolean(user.email_verified_at));
    const initials = $derived(user.name.trim().split(/\s+/).slice(0,2).map(n=>n[0]).join('').toUpperCase() || 'C');
</script>
<AppHead title="Profil akun" />
<div class="cl-setting-profile">
    <section class="cl-setting-panel" aria-labelledby="profile-heading">
        <div class="cl-setting-panel-head"><h2 id="profile-heading">Informasi profil</h2><p>Perbarui nama dan alamat email yang digunakan untuk masuk ke Cutlane.</p></div>
        <Form {...ProfileController.update.form()} options={{ preserveScroll: true }}>
            {#snippet children({ errors, processing, recentlySuccessful })}
                <div class="cl-setting-panel-body cl-setting-fields">
                    <div class="cl-field"><label for="name">Nama lengkap</label><input id="name" name="name" value={user.name} required autocomplete="name" placeholder="Nama lengkap" aria-invalid={Boolean(errors.name)} /><InputError message={errors.name}/></div>
                    <div class="cl-field"><label for="email">Alamat email</label><input id="email" type="email" name="email" value={user.email} required autocomplete="email" placeholder="nama@email.com" aria-invalid={Boolean(errors.email)} /><InputError message={errors.email}/><small>Perubahan alamat email memerlukan verifikasi ulang.</small></div>
                    {#if Boolean(page.props.mustVerifyEmail) && !verified}
                        <div class="cl-setting-notice"><p>Email belum terverifikasi.</p><Link href={send()} as="button" class="cl-setting-link">Kirim ulang email verifikasi</Link>{#if page.props.status==='verification-link-sent'}<p role="status">Tautan verifikasi baru sudah dikirim.</p>{/if}</div>
                    {/if}
                </div>
                <div class="cl-setting-panel-foot"><p role="status">{recentlySuccessful?'Perubahan berhasil disimpan.':'Pastikan informasi akun tetap akurat.'}</p><button type="submit" class="cl-btn" disabled={processing} data-test="update-profile-button">{processing?'Menyimpan…':'Simpan perubahan'} <span aria-hidden="true">↗</span></button></div>
            {/snippet}
        </Form>
    </section>
    <aside class="cl-setting-identity" aria-label="Ringkasan akun"><div class="cl-setting-identity-top"><span class="cl-setting-avatar large" aria-hidden="true">{initials}</span><h2>{user.name}</h2><p>{user.email}</p></div><dl><div><dt>Jenis akun</dt><dd>{user.platform_role==='admin'?'Administrator':'Akun Cutlane'}</dd></div><div><dt>Verifikasi email</dt><dd class:unverified={!verified}>{verified?'Terverifikasi':'Belum terverifikasi'}</dd></div></dl><Link class="cl-setting-link" href="/settings/security">Kelola keamanan akun ↗</Link></aside>
</div>
{#if Boolean(page.props.canDeleteAccount) && user.platform_role!=='admin'}
    <DeleteUser />
{:else}
    <section class="cl-setting-panel cl-setting-restricted"><div><h2>Pengelolaan akun</h2><p>Penghapusan mandiri tidak tersedia untuk akun ini. Hubungi pengelola platform jika kamu perlu menutup akun.</p></div></section>
{/if}
