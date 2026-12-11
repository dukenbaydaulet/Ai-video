<script setup>
import { computed, ref, watch } from 'vue';
import Pill from './Pill.vue';
import { sceneStatus } from '../ui.js';
import { openImage } from '../lightbox.js';

const props = defineProps({
    scene: Object,
    aspect: String,
    activeTask: String, // ағымдағы агент осы кадрмен жұмыс істеп жатса
});
const emit = defineEmits(['regenerate']);

const selected = ref(null); // таңдалған видео нұсқасының индексі
watch(() => props.scene.videos.length, () => (selected.value = null));
const current = computed(() => {
    const v = props.scene.videos;
    if (!v.length) return null;
    return v[selected.value ?? v.length - 1];
});
const busy = computed(() => ['prompted', 'framed', 'video_generated'].includes(props.scene.status) || !!props.activeTask);
const scoreTone = (s) => (s >= 80 ? 'tone-ok' : s >= 70 ? 'tone-warn' : 'tone-bad');
const copied = ref(false);
function copyPrompt() {
    navigator.clipboard?.writeText(props.scene.prompt || '');
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <article class="panel">
        <div class="panel-head">
            <span class="scene-num">{{ scene.number }}</span>
            <div class="stack" style="gap: 2px">
                <h3>{{ scene.title || 'Кадр ' + scene.number }}</h3>
                <span class="muted small">{{ scene.duration }} секунд · {{ scene.characters.join(', ') || 'кейіпкерсіз' }}</span>
            </div>
            <span class="spacer"></span>
            <span v-if="activeTask" class="small tone-work">{{ activeTask }}</span>
            <Pill :map="sceneStatus" :value="scene.status" />
        </div>

        <div class="scene">
            <div class="stack">
                <div class="box">
                    <h4>Сахна</h4>
                    <p>{{ scene.description }}</p>
                    <p v-if="scene.action && scene.action !== scene.description" class="small muted" style="margin-top: 6px">Әрекет: {{ scene.action }}</p>
                    <p v-if="scene.dialogue" class="small" style="margin-top: 6px">💬 {{ scene.dialogue }}</p>
                    <p class="small muted" style="margin-top: 6px">🎥 {{ scene.camera }} <span v-if="scene.location">· 📍 {{ scene.location }}</span></p>
                    <p v-if="scene.user_note" class="small tone-warn" style="margin-top: 6px">Сіздің ескертуіңіз: {{ scene.user_note }}</p>
                </div>

                <div class="box">
                    <div class="row" style="justify-content: space-between; margin-bottom: 6px">
                        <h4 style="margin: 0">Видео промпт (EN)</h4>
                        <button v-if="scene.prompt" class="btn sm ghost" @click="copyPrompt">{{ copied ? '✓ Көшірілді' : 'Көшіру' }}</button>
                    </div>
                    <p v-if="scene.prompt" class="mono pre">{{ scene.prompt }}</p>
                    <p v-else class="muted small">Промпт-жазушы әлі жазған жоқ.</p>
                    <details v-if="scene.prompt_review?.changed && scene.original_prompt" style="margin-top: 8px">
                        <summary>Түзетуге дейінгі нұсқа</summary>
                        <p class="mono pre muted" style="margin-top: 6px">{{ scene.original_prompt }}</p>
                    </details>
                </div>

                <div v-if="scene.prompt_review" class="box">
                    <h4>Промпт-тексеруші</h4>
                    <p class="small">
                        <span :class="scene.prompt_review.approved ? 'tone-ok' : 'tone-warn'">{{ scene.prompt_review.approved ? '✓ Мақұлданды' : '✎ Түзетілді' }}</span>
                        <span v-if="scene.prompt_review.changed" class="muted"> · промпт жақсартылды</span>
                        <span v-if="!scene.prompt_review.frame_ok" class="tone-warn"> · кадр суретінде ескерту</span>
                    </p>
                    <p v-if="scene.prompt_review.summary" class="small muted">{{ scene.prompt_review.summary }}</p>
                    <ul v-if="scene.prompt_review.issues?.length" class="issues small tone-warn">
                        <li v-for="(i, k) in scene.prompt_review.issues" :key="k">{{ i }}</li>
                    </ul>
                </div>

                <div class="box">
                    <h4>Бастапқы кадр <span v-if="scene.frame_attempts > 1" class="muted">· {{ scene.frame_attempts }} әрекет</span></h4>
                    <div class="media" style="border: 0">
                        <div class="img" :class="aspect === '9:16' ? 'tall' : 'wide'" style="border-radius: 8px" @click="openImage(scene.frame_url)">
                            <img v-if="scene.frame_url" :src="scene.frame_url" alt="" loading="lazy" />
                            <div v-else class="placeholder">
                                <div v-if="scene.status === 'prompted'" class="spinner"></div>
                                {{ scene.status === 'prompted' ? 'Жасалып жатыр…' : 'Әлі жоқ' }}
                            </div>
                        </div>
                    </div>
                    <p v-if="scene.frame_description" class="small muted" style="margin-top: 6px">{{ scene.frame_description }}</p>
                </div>
            </div>

            <div class="stack">
                <div class="player" :class="{ tall: aspect === '9:16' }">
                    <video v-if="current" :key="current.url" :src="current.url" controls preload="metadata" playsinline></video>
                    <div v-else class="placeholder muted small" style="text-align: center">
                        <div v-if="busy && ['ready', 'video_generated'].includes(scene.status)" class="spinner"></div>
                        {{ busy && scene.status === 'ready' ? 'Видео жасалып жатыр…' : 'Видео әлі жоқ' }}
                    </div>
                </div>

                <div v-if="scene.videos.length" class="row" style="justify-content: space-between">
                    <div class="versions">
                        <button v-for="(v, i) in scene.videos" :key="i" class="version"
                                :class="{ on: (selected ?? scene.videos.length - 1) === i }" @click="selected = i">
                            v{{ v.version }}
                            <span v-if="v.review" :class="v.review.passed ? 'tone-ok' : 'tone-bad'">{{ v.review.passed ? '✓' : '✗' }} {{ v.review.score }}</span>
                            <span v-else class="tone-work">…</span>
                        </button>
                    </div>
                    <a v-if="current" class="btn sm" :href="current.download">⬇ Жүктеп алу</a>
                </div>

                <div v-if="current?.review" class="box">
                    <h4>Видео-тексеруші · v{{ current.version }}</h4>
                    <p class="small">
                        <span class="score" :class="scoreTone(current.review.score)">Ұпай {{ current.review.score }}/100</span>
                        · <span :class="current.review.passed ? 'tone-ok' : 'tone-bad'">{{ current.review.passed ? 'Мақұлданды' : 'Қайта жасауға жіберілді' }}</span>
                    </p>
                    <p v-if="current.review.summary" class="small muted">{{ current.review.summary }}</p>
                    <ul v-if="current.review.issues?.length" class="issues small tone-warn">
                        <li v-for="(i, k) in current.review.issues" :key="k">{{ i }}</li>
                    </ul>
                    <p v-if="current.review.fix_instructions && !current.review.passed" class="small mono muted" style="margin-top: 6px">
                        Түзету нұсқауы: {{ current.review.fix_instructions }}
                    </p>
                </div>
                <div v-else-if="current" class="box small tone-work">Видео-тексеруші қарап жатыр…</div>
                <p v-if="current?.note" class="small muted">Бұл нұсқа мына нұсқаумен жасалды: {{ current.note }}</p>

                <div class="row">
                    <button class="btn sm" :disabled="busy || !scene.prompt" @click="emit('regenerate', scene, 'video')">↻ Видеоны қайта жасау</button>
                    <button class="btn sm ghost" :disabled="busy || !scene.prompt" @click="emit('regenerate', scene, 'frame')">Кадр + видео</button>
                    <button class="btn sm ghost" :disabled="busy" @click="emit('regenerate', scene, 'full')">Промпттан бастап</button>
                </div>
            </div>
        </div>
    </article>
</template>
