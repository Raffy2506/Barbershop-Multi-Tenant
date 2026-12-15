<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import ManageTwoFactor from '@/components/ManageTwoFactor.svelte';
    import ManagePasskeys from '@/components/ManagePasskeys.svelte';
    import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.svelte';
    const canManageTwoFactor = $derived(Boolean(page.props.canManageTwoFactor));
    const requiresConfirmation = $derived(Boolean(page.props.requiresConfirmation));
    const twoFactorEnabled = $derived(Boolean(page.props.twoFactorEnabled));
    const canManagePasskeys = $derived(Boolean(page.props.canManagePasskeys));
    const passkeys = $derived((Array.isArray(page.props.passkeys)?page.props.passkeys:[]) as ManagePasskeysProps['passkeys']);
    let { passwordRules }: { passwordRules: string } = $props();
</script>
<AppHead title="Keamanan akun" />
<section class="cl-setting-panel" aria-labelledby="password-heading">
    <div class="cl-setting-panel-head"><h2 id="password-heading">Ubah kata sandi</h2><p>Gunakan kata sandi yang unik untuk menjaga keamanan akun.</p></div>
    <Form {...SecurityController.update.form()} options={{ preserveScroll:true }} resetOnSuccess resetOnError={['password','password_confirmation','current_password']}>
        {#snippet children({errors,processing,recentlySuccessful})}
            <div class="cl-setting-panel-body cl-setting-fields cl-setting-password-fields">
                <div class="cl-field"><label for="current_password">Kata sandi saat ini</label><PasswordInput id="current_password" name="current_password" autocomplete="current-password" required/><InputError message={errors.current_password}/></div>
                <div class="cl-field"><label for="password">Kata sandi baru</label><PasswordInput id="password" name="password" autocomplete="new-password" passwordrules={passwordRules} required/><InputError message={errors.password}/></div>
                <div class="cl-field"><label for="password_confirmation">Ulangi kata sandi baru</label><PasswordInput id="password_confirmation" name="password_confirmation" autocomplete="new-password" passwordrules={passwordRules} required/><InputError message={errors.password_confirmation}/></div>
            </div>
            <div class="cl-setting-panel-foot"><p role="status">{recentlySuccessful?'Kata sandi berhasil diperbarui.':'Jangan gunakan kata sandi yang sama dengan layanan lain.'}</p><button class="cl-btn" type="submit" disabled={processing} data-test="update-password-button">{processing?'Menyimpan…':'Simpan kata sandi'} <span aria-hidden="true">↗</span></button></div>
        {/snippet}
    </Form>
</section>
{#if canManageTwoFactor}<section class="cl-setting-panel cl-setting-security-extra"><ManageTwoFactor {canManageTwoFactor} {requiresConfirmation} {twoFactorEnabled}/></section>{/if}
{#if canManagePasskeys}<section class="cl-setting-panel cl-setting-security-extra"><ManagePasskeys {canManagePasskeys} {passkeys}/></section>{/if}
