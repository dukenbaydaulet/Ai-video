<script setup>
import { Link } from "@inertiajs/vue3";
</script>
<template>
    <div class="admin-layout">
        <aside>
            <strong>Әкімші панелі</strong>
            <nav aria-label="Әкімші мәзірі">
                <Link href="/admin">Қолданушылар</Link>
                <Link href="/">Студияға өту</Link>
                <Link href="/logout" method="post" as="button">Шығу</Link>
            </nav>
        </aside>
        <main><slot /></main>
    </div>
</template>
<style scoped>
.admin-layout { min-height: 100svh; display: grid; grid-template-columns: 210px 1fr; }
aside { padding: 36px 20px; background: var(--surface); border-right: 1px solid var(--line); }
aside strong { font-size: 21px; }
nav { display: grid; gap: 8px; margin-top: 32px; }
nav a, nav button { text-align: left; text-decoration: none; color: var(--muted); padding: 10px 12px; background: transparent; border: 0; font: inherit; cursor: pointer; }
nav [aria-current], nav :hover { background: var(--accent-soft); border-radius: 8px; color: var(--text); }
main { width: 100%; max-width: 1350px; margin: 0 auto; padding: clamp(18px, 4vw, 64px); }
@media(max-width: 650px) { .admin-layout { display: block; } aside { padding: 16px; } nav { display: flex; flex-wrap: wrap; margin-top: 8px; } }
</style>
