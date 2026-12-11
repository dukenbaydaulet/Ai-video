<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const studio = computed(() => usePage().props.studio);
</script>

<template>
    <header class="topbar">
        <Link href="/" class="brand"><span class="brand-logo">🎬</span> AI Видео Студия</Link>
        <span class="muted small">7 агенттік конвейер</span>
        <span class="spacer"></span>
        <span v-if="studio.fake" class="pill tone-warn">Демо-режим</span>
        <span v-else-if="studio.configured" class="pill tone-ok" :title="`${studio.models.text} · ${studio.models.image} · ${studio.models.video}`">Gemini қосулы</span>
        <span v-else class="pill tone-bad">API кілті жоқ</span>
        <slot />
    </header>
</template>
