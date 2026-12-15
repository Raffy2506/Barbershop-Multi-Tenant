<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
    import InputError from '@/components/InputError.svelte';
    let dialog: HTMLDialogElement;
</script>
<section class="cl-setting-panel cl-setting-danger" aria-labelledby="delete-heading">
    <div><h2 id="delete-heading">Hapus akun</h2><p>Penghapusan akun bersifat permanen dan tidak dapat dibatalkan.</p></div>
    <button type="button" class="cl-btn danger-outline" data-test="delete-user-button" onclick={()=>dialog.showModal()}>Hapus akun</button>
</section>
<dialog class="cl-setting-dialog" aria-labelledby="confirm-delete-title" bind:this={dialog}>
    <Form {...ProfileController.destroy.form()} options={{ preserveScroll:true }} resetOnError={['password']}>
        {#snippet children({ errors, processing })}
            <div class="cl-setting-panel-head"><h2 id="confirm-delete-title">Hapus akun secara permanen?</h2><p>Masukkan kata sandi untuk mengonfirmasi penghapusan akun. Tindakan ini tidak dapat dibatalkan.</p></div>
            <div class="cl-setting-panel-body"><div class="cl-field"><label for="delete-password">Kata sandi</label><input id="delete-password" name="password" type="password" autocomplete="current-password" required/><InputError message={errors.password}/></div></div>
            <div class="cl-setting-panel-foot"><button type="button" class="cl-btn secondary" disabled={processing} onclick={()=>dialog.close()}>Batal</button><button type="submit" class="cl-btn danger" disabled={processing} data-test="confirm-delete-user-button">{processing?'Memproses…':'Hapus akun'}</button></div>
        {/snippet}
    </Form>
</dialog>
