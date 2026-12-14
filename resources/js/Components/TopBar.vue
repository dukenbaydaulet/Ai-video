<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from './Icon.vue';
import { money, moneyTitle } from '../ui.js';

const studio = computed(() => usePage().props.studio);

</script>

<template>
    <header class="topbar">
        <div class="topbar-inner">
            <Link href="/" class="brand" aria-label="Басты бет">
                <span class="brand-logo"><Icon name="film" :size="18" /></span>
                <span class="brand-text">AI Видео Студия<small>5 агенттік конвейер</small></span>
            </Link>
            <span class="spacer"></span>
            <slot />
            <Link v-if="$page.props.isAdmin" href="/admin" class="pill">Әкімші панелі</Link>
            <Link href="/logout" method="post" as="button" class="pill">Шығу</Link>
            <span v-if="studio.usage && studio.usage.calls" class="pill" :title="'Барлық жоба. ' + moneyTitle(studio.usage)">
                <Icon name="coins" :size="13" /> Барлығы: {{ money(studio.usage) }}
            </span>
            <span v-if="studio.fake" class="pill tone-warn" title="API кілтінсіз жалған мәтін мен суреттер жасалады">Демо-режим</span>
            <span v-else-if="studio.configured" class="pill tone-ok" :title="`${studio.models.text} · ${studio.models.image}`">OpenAI қосулы</span>
            <span v-else class="pill tone-bad" :title="(studio.missing || []).join(', ')">API кілті жоқ</span>
        </div>
    </header>
</template>
