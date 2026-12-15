<script lang="ts">
 import type { Snippet } from 'svelte';
 import { Link } from '@inertiajs/svelte';
 import Brand from '@/cutlane/components/Brand.svelte';
 let {title='',description='',children}:{title?:string;description?:string;children?:Snippet}=$props();
</script>
<div class="cl cl-auth cl-auth-v2">
 <main class="cl-auth-main"><div class="cl-auth-top"><Brand/><Link href="/" class="cl-auth-back">← Beranda</Link></div><div class="cl-auth-form"><h1>{title}</h1><p class="cl-auth-description">{description}</p>{@render children?.()}</div><div class="cl-auth-footer"><span>© Cutlane</span><span>Platform reservasi barbershop</span></div></main>
 <aside class="cl-auth-side"><div class="cl-auth-photo"><img src="https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&amp;fit=crop&amp;w=1500&amp;q=85" alt="Interior barbershop" onerror={(e)=>e.currentTarget.hidden=true}/></div><div class="cl-auth-editorial"><h2>Jadwal yang pas.<br>Gaya pilihanmu.</h2><p>Temukan barbershop independen dan atur kunjungan dalam satu platform.</p><Link href="/barbershops" class="cl-auth-explore">Jelajahi barbershop <span aria-hidden="true">↗</span></Link></div></aside>
</div>
