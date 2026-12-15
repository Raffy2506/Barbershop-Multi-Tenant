<script module lang="ts">
 export const layout={title:'Selamat datang kembali.',description:'Masuk untuk mengatur reservasi dan akun Cutlane kamu.'};
</script>
<script lang="ts">
 import {Form,Link} from '@inertiajs/svelte';
 import AppHead from '@/components/AppHead.svelte';
 import InputError from '@/components/InputError.svelte';
 import PasskeyVerify from '@/components/PasskeyVerify.svelte';
 import {register} from '@/routes';
 import {store} from '@/routes/login';
 import {request} from '@/routes/password';
 let {status='',canResetPassword}:{status?:string;canResetPassword:boolean}=$props();
 let show=$state(false), passkey=$state(false);
</script>
<AppHead title="Masuk"/>
{#if status}<div class="cl-notice" role="status">{status}</div>{/if}
<Form {...store.form()} resetOnSuccess={['password']} class="cl-login-form">
 {#snippet children({errors,processing})}
 <label class="cl-field" for="email">Email<input id="email" name="email" type="email" autocomplete="email" placeholder="nama@email.com" required/><InputError message={errors.email}/></label>
 <div class="cl-field"><div class="cl-login-label"><label for="password">Kata sandi</label>{#if canResetPassword}<Link href={request()}>Lupa kata sandi?</Link>{/if}</div><div class="cl-login-password"><input id="password" name="password" type={show?'text':'password'} autocomplete="current-password" placeholder="Masukkan kata sandi" required/><button type="button" aria-label={show?'Sembunyikan kata sandi':'Tampilkan kata sandi'} onclick={()=>show=!show}>{show?'Sembunyikan':'Lihat'}</button></div><InputError message={errors.password}/></div>
 <label class="cl-login-remember"><input type="checkbox" name="remember" value="1"/> Ingat saya</label>
 <button class="cl-btn cl-login-submit" type="submit" disabled={processing} data-test="login-button">{processing?'Sedang masuk…':'Masuk ke Cutlane'}<span aria-hidden="true">↗</span></button>
 {/snippet}
</Form>
<button class="cl-login-passkey" type="button" aria-expanded={passkey} onclick={()=>passkey=!passkey}>Masuk dengan passkey <span aria-hidden="true">{passkey?'−':'+'}</span></button>
{#if passkey}<div class="cl-login-passkey-panel"><PasskeyVerify label="Gunakan passkey" loadingLabel="Memverifikasi…" separator=""/></div>{/if}
<p class="cl-login-register">Belum punya akun? <Link href={register()}>Daftar sekarang ↗</Link></p>
