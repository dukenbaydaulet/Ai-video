<script setup>
import Pill from './Pill.vue';
import { photoStatus } from '../ui.js';
import { openImage } from '../lightbox.js';

const props = defineProps({
    photo: Object,
    title: String,
    working: Boolean,
    canRegenerate: { type: Boolean, default: true },
});
const emit = defineEmits(['regenerate']);

const scoreTone = (s) => (s >= 80 ? 'tone-ok' : s >= 70 ? 'tone-warn' : 'tone-bad');
</script>

<template>
    <div class="media">
        <div class="img" @click="openImage(photo.url)">
            <img v-if="photo.url && !(working && photo.status === 'pending')" :src="photo.url" alt="" loading="lazy" />
            <div v-else class="placeholder">
                <div v-if="working" class="spinner"></div>
                {{ working ? 'Жасалып жатыр…' : 'Кезекте' }}
            </div>
        </div>
        <div class="meta">
            <div class="row" style="justify-content: space-between; gap: 6px">
                <b>{{ title }}</b>
                <Pill v-if="photo.kind !== 'original'" :map="photoStatus" :value="photo.status" />
            </div>
            <template v-if="photo.review">
                <div class="row small" style="gap: 8px">
                    <span class="score" :class="scoreTone(photo.review.score)">Ұпай: {{ photo.review.score }}</span>
                    <span class="muted">әрекет {{ photo.attempts }}</span>
                </div>
                <div v-if="photo.review.summary" class="small muted">{{ photo.review.summary }}</div>
                <ul v-if="photo.review.issues?.length" class="issues small tone-warn">
                    <li v-for="(i, k) in photo.review.issues" :key="k">{{ i }}</li>
                </ul>
            </template>
            <details v-if="photo.history?.length">
                <summary>Алдыңғы нұсқалар ({{ photo.history.length }})</summary>
                <div class="row" style="margin-top: 6px">
                    <img v-for="(h, k) in photo.history" :key="k" :src="h.url" style="width: 52px; height: 52px; object-fit: cover; border-radius: 6px; cursor: zoom-in"
                         :title="h.review?.issues?.join('; ')" @click="openImage(h.url)" />
                </div>
            </details>
            <div v-if="photo.kind !== 'original'" class="row" style="gap: 6px">
                <button v-if="canRegenerate" class="btn sm" :disabled="photo.status === 'pending' || photo.status === 'generated'" @click="emit('regenerate', photo)">↻ Қайта жасау</button>
                <a v-if="photo.download" class="btn sm ghost" :href="photo.download">⬇</a>
            </div>
        </div>
    </div>
</template>
