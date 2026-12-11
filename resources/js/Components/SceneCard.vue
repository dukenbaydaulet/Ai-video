<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';
import Pill from './Pill.vue';
import { sceneStatus } from '../ui.js';
import { openImage } from '../lightbox.js';

const props = defineProps({
    scene: Object,
    aspect: String,
    activeTask: String, // ағымдағы агент осы кадрмен жұмыс істеп жатса
});
const emit = defineEmits(['regenerate']);

const tall = computed(() => props.aspect === '9:16');
const busy = computed(() => ['prompted', 'framed'].includes(props.scene.status) || !!props.activeTask);
const frameWaiting = computed(() => !props.scene.frame_url && props.scene.status === 'prompted');

const copied = ref(false);
async function copyPrompt() {
    const text = props.scene.prompt || '';
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        // http:// (localhost емес) мекенжайда clipboard API жоқ: ескі тәсіл.
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
    }
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <article class="scene-card" :class="{ active: activeTask }">
        <header class="scene-head">
            <span class="scene-num">{{ scene.number }}</span>
            <div class="scene-title">
                <h3>{{ scene.title || 'Кадр ' + scene.number }}</h3>
                <div class="scene-meta">
                    <span><Icon name="clock" :size="13" /> {{ scene.duration }} с</span>
                    <span><Icon name="users" :size="13" /> {{ scene.characters.join(', ') || 'кейіпкерсіз' }}</span>
                    <span v-if="scene.location"><Icon name="pin" :size="13" /> {{ scene.location }}</span>
                </div>
            </div>
            <Pill :map="sceneStatus" :value="scene.status" />
        </header>

        <div v-if="activeTask" class="scene-now"><span class="spinner xs"></span>{{ activeTask }}</div>

        <div class="scene-body" :class="{ tall }">
            <!-- Бастапқы кадр суреті -->
            <div class="scene-media">
                <button type="button" class="player frame-view" :class="{ tall }" :disabled="!scene.frame_url" aria-label="Бастапқы кадрды үлкейту"
                        @click="openImage(scene.frame_url, scene.frame_download)">
                    <img v-if="scene.frame_url" :key="scene.frame_url" :src="scene.frame_url" alt="" loading="lazy" />
                    <span v-else class="placeholder">
                        <span v-if="frameWaiting" class="spinner"></span>
                        <Icon v-else name="image" :size="30" />
                        {{ frameWaiting ? 'Кадр суреті жасалып жатыр…' : 'Кадр суреті әлі жоқ' }}
                    </span>
                    <span v-if="scene.frame_url" class="frame-zoom"><Icon name="maximize" :size="15" /></span>
                </button>

                <div class="versions-bar">
                    <span class="small muted">
                        Бастапқы кадр<span v-if="scene.frame_attempts > 1"> · {{ scene.frame_attempts }} әрекет</span>
                    </span>
                    <a v-if="scene.frame_download" class="btn sm primary" :href="scene.frame_download"><Icon name="download" :size="15" /> Суретті жүктеу</a>
                </div>
                <p v-if="scene.frame_description" class="small muted clamp-3">{{ scene.frame_description }}</p>
            </div>

            <!-- Мәтін: промпт, сахна, тексеруші -->
            <div class="scene-info">
                <section class="box prompt-box">
                    <div class="box-head">
                        <h4>Видео промпт <span class="faint">(EN)</span></h4>
                        <button v-if="scene.prompt" type="button" class="btn sm" :class="copied ? '' : 'primary'" @click="copyPrompt">
                            <Icon :name="copied ? 'check' : 'copy'" :size="14" /> {{ copied ? 'Көшірілді' : 'Промптты көшіру' }}
                        </button>
                    </div>
                    <p v-if="scene.prompt" class="mono pre prompt-text">{{ scene.prompt }}</p>
                    <p v-else class="small faint">Промпт-жазушы әлі жазған жоқ.</p>
                    <p v-if="scene.prompt" class="small faint">Суретті және осы промптты видео сервисіне жүктеп, {{ scene.duration }} секундтық видео жасаңыз.</p>
                    <details v-if="scene.prompt_review?.changed && scene.original_prompt" class="history">
                        <summary>Түзетуге дейінгі нұсқа</summary>
                        <p class="mono pre muted prompt-text">{{ scene.original_prompt }}</p>
                    </details>
                </section>

                <section class="box">
                    <h4>Сахна</h4>
                    <p>{{ scene.description }}</p>
                    <p v-if="scene.action && scene.action !== scene.description" class="small muted">Әрекет: {{ scene.action }}</p>
                    <p v-if="scene.dialogue" class="small quote"><Icon name="chat" :size="13" /> {{ scene.dialogue }}</p>
                    <p v-if="scene.camera" class="small muted"><Icon name="camera" :size="13" /> {{ scene.camera }}</p>
                    <p v-if="scene.user_note" class="note small"><b>Сіздің ескертуіңіз:</b> {{ scene.user_note }}</p>
                </section>

                <section v-if="scene.prompt_review" class="box">
                    <h4>Промпт-тексеруші</h4>
                    <p class="small review-line">
                        <span :class="scene.prompt_review.approved ? 'tone-ok' : 'tone-warn'">
                            <Icon :name="scene.prompt_review.approved ? 'check' : 'pen'" :size="13" />
                            {{ scene.prompt_review.approved ? 'Мақұлданды' : 'Түзетілді' }}
                        </span>
                        <span v-if="scene.prompt_review.changed" class="muted">промпт жақсартылды</span>
                        <span v-if="!scene.prompt_review.frame_ok" class="tone-warn">кадр суретінде ескерту бар</span>
                    </p>
                    <p v-if="scene.prompt_review.summary" class="small muted">{{ scene.prompt_review.summary }}</p>
                    <ul v-if="scene.prompt_review.issues?.length" class="issues small">
                        <li v-for="(i, k) in scene.prompt_review.issues" :key="k">{{ i }}</li>
                    </ul>
                </section>
            </div>
        </div>

        <footer class="scene-actions">
            <span class="small faint">Қайта жасау:</span>
            <button type="button" class="btn sm" :disabled="busy || !scene.prompt" title="Промпт сақталады, бастапқы кадр суреті қайта жасалады" @click="emit('regenerate', scene, 'frame')">
                <Icon name="image" :size="15" /> Тек кадр суреті
            </button>
            <button type="button" class="btn sm" :disabled="busy" title="Промпт пен кадр суреті қайта жасалады" @click="emit('regenerate', scene, 'full')">
                <Icon name="prompt" :size="15" /> Промпт + кадр
            </button>
        </footer>
    </article>
</template>
