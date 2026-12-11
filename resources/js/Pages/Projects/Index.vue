<script setup>
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TopBar from '../../Components/TopBar.vue';
import Pill from '../../Components/Pill.vue';
import { projectStatus } from '../../ui.js';

const props = defineProps({ projects: Array });
const studio = computed(() => usePage().props.studio);

const form = useForm({
    title: '',
    script: '',
    aspect_ratio: '16:9',
    resolution: '720p',
    autostart: true,
    photos: [],
});
const previews = ref([]);
const over = ref(false);
const fileInput = ref(null);

function addFiles(list) {
    for (const f of Array.from(list)) {
        if (!f.type.startsWith('image/') || form.photos.length >= 10) continue;
        form.photos.push(f);
        previews.value.push(URL.createObjectURL(f));
    }
}
function removePhoto(i) {
    URL.revokeObjectURL(previews.value[i]);
    form.photos.splice(i, 1);
    previews.value.splice(i, 1);
}
function onDrop(e) {
    over.value = false;
    addFiles(e.dataTransfer.files);
}
function submit() {
    form.post('/projects', { forceFormData: true });
}

const photoErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('photos')).map(([, v]) => v));

// Жұмыс істеп тұрған жобалар болса, тізімді жаңартып тұру.
let timer;
onMounted(() => {
    timer = setInterval(() => {
        if (props.projects.some((p) => p.status === 'running')) router.reload({ only: ['projects'] });
    }, 5000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Жобалар" />
    <TopBar />
    <main class="container grid" style="gap: 24px">
        <div v-if="!studio.configured && !studio.fake" class="banner warn">
            <span>⚠️</span>
            <div>
                <b>Gemini API кілті орнатылмаған.</b> <code>.env</code> файлына <code>GEMINI_API_KEY=...</code> жазып, start.bat-ты қайта іске қосыңыз.
                Кілтсіз тексеру үшін <code>STUDIO_FAKE_AI=true</code> (демо-режим) қойыңыз.
            </div>
        </div>

        <section class="panel">
            <div class="panel-head">
                <h2>Жаңа жоба</h2>
                <span class="muted small">Сценарий + 1–10 фото → агенттер кадр-кадрымен видео жасайды</span>
            </div>
            <form class="grid" style="grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 18px" @submit.prevent="submit">
                <div class="stack">
                    <label class="field">
                        Жоба атауы
                        <input v-model="form.title" type="text" placeholder="Мысалы: Таудағы таң" maxlength="150" />
                        <span v-if="form.errors.title" class="error">{{ form.errors.title }}</span>
                    </label>
                    <label class="field">
                        Сценарий
                        <span class="hint">Қысқаша жазсаңыз да болады — Сценарист агенті толықтырып, кадрларға бөледі.</span>
                        <textarea v-model="form.script" rows="11" placeholder="Кейіпкер кім, не болады, қай жерде, қандай көңіл-күй…"></textarea>
                        <span v-if="form.errors.script" class="error">{{ form.errors.script }}</span>
                    </label>
                </div>
                <div class="stack">
                    <div class="field">
                        <b>Фотолар ({{ form.photos.length }}/10)</b>
                        <span class="hint muted small">Кейіпкерлердің анық фотолары. Фото-агент сапасын көтеріп, алды/жаны/арты ракурстарын жасайды.</span>
                    </div>
                    <div class="dropzone" :class="{ over }" @click="fileInput.click()"
                         @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="onDrop">
                        📷 Фотоларды осында сүйреңіз немесе басып таңдаңыз
                        <input ref="fileInput" type="file" accept="image/*" multiple hidden @change="addFiles($event.target.files); $event.target.value = ''" />
                    </div>
                    <div v-if="previews.length" class="thumbs">
                        <div v-for="(src, i) in previews" :key="src" class="thumb">
                            <img :src="src" alt="" />
                            <span class="n">#{{ i + 1 }}</span>
                            <button type="button" class="x" @click="removePhoto(i)">×</button>
                        </div>
                    </div>
                    <span v-for="e in photoErrors" :key="e" class="error">{{ e }}</span>

                    <div class="row" style="margin-top: 6px">
                        <div class="stack" style="gap: 6px">
                            <b class="small">Пішім</b>
                            <div class="seg">
                                <button type="button" :class="{ on: form.aspect_ratio === '16:9' }" @click="form.aspect_ratio = '16:9'">16:9</button>
                                <button type="button" :class="{ on: form.aspect_ratio === '9:16' }" @click="form.aspect_ratio = '9:16'">9:16</button>
                            </div>
                        </div>
                        <div class="stack" style="gap: 6px">
                            <b class="small">Сапа</b>
                            <div class="seg">
                                <button type="button" :class="{ on: form.resolution === '720p' }" @click="form.resolution = '720p'">720p</button>
                                <button type="button" :class="{ on: form.resolution === '1080p' }" @click="form.resolution = '1080p'">1080p</button>
                            </div>
                        </div>
                    </div>
                    <label class="row small" style="gap: 8px; cursor: pointer">
                        <input v-model="form.autostart" type="checkbox" /> Құрған соң бірден іске қосу
                    </label>
                    <button class="btn primary" type="submit" :disabled="form.processing" style="align-self: flex-start; margin-top: 6px">
                        {{ form.processing ? 'Жүктелуде…' : '🚀 Жобаны құру' }}
                    </button>
                </div>
            </form>
        </section>

        <section>
            <div class="panel-head"><h2>Жобалар</h2><span class="muted small">{{ projects.length }}</span></div>
            <div v-if="!projects.length" class="panel muted">Әзірге жоба жоқ.</div>
            <div class="grid projects">
                <Link v-for="p in projects" :key="p.id" :href="`/projects/${p.id}`" class="panel project-card">
                    <div class="cover" :style="p.cover ? { backgroundImage: `url('${p.cover}')` } : {}"></div>
                    <div class="body">
                        <div class="row" style="justify-content: space-between">
                            <h3>{{ p.title }}</h3>
                            <Pill :map="projectStatus" :value="p.status" />
                        </div>
                        <div class="muted small">{{ p.created_at }} · {{ p.videos }}/{{ p.scenes }} кадр дайын</div>
                        <div v-if="p.status === 'running' && p.current_task" class="small tone-work">{{ p.current_task }}</div>
                    </div>
                </Link>
            </div>
        </section>
    </main>
</template>
