<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from './Icon.vue';

const studio = computed(() => usePage().props.studio);
const names = { openai: 'OpenAI', gemini: 'Gemini' };
const connected = computed(() => (studio.value.providers || []).map((p) => names[p] || p).join(' + '));
</script>

<template>
    <header class="topbar">
        <div class="topbar-inner">
            <Link href="/" class="brand" aria-label="Басты бет">
                <span class="brand-logo"><Icon name="film" :size="18" /></span>
                <span class="brand-text">AI Видео Студия<small>7 агенттік конвейер</small></span>
            </Link>
            <span class="spacer"></span>
            <slot />
            <span v-if="studio.fake" class="pill tone-warn" title="API кілтінсіз жалған суреттер мен видео жасалады">Демо-режим</span>
            <span v-else-if="studio.configured" class="pill tone-ok" :title="`${studio.models.text} · ${studio.models.image} · ${studio.models.video}`">{{ connected }} қосулы</span>
            <span v-else class="pill tone-bad" :title="(studio.missing || []).join(', ')">API кілті жоқ</span>
        </div>
    </header>
</template>
