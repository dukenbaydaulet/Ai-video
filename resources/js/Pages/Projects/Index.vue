<script setup>
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TopBar from '../../Components/TopBar.vue';
import Overlays from '../../Components/Overlays.vue';
import Icon from '../../Components/Icon.vue';
import Pill from '../../Components/Pill.vue';
import { projectStatus, toast } from '../../ui.js';
import { openImage } from '../../lightbox.js';

const props = defineProps({ projects: Array });
const studio = computed(() => usePage().props.studio);

const MAX_PHOTOS = 10;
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
const preparing = ref(0); // кішірейтіліп жатқан фото саны
const fileInput = ref(null);

/**
 * Үлкен фотоны жүктемес бұрын браузерде 2048px-ке дейін кішірейтеміз
 * (сервер бәрібір осы өлшемге келтіреді): телефоннан жүктеу әлдеқайда тез әрі сенімді.
 */
async function shrink(file) {
    if (file.size < 1.5 * 1024 * 1024 || !window.createImageBitmap) return file;
    try {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, 2048 / Math.max(bmp.width, bmp.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bmp.width * scale);
        canvas.height = Math.round(bmp.height * scale);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height);
        bmp.close?.();
        const blob = await new Promise((res) => canvas.toBlob(res, 'image/jpeg', 0.92));
        if (!blob || blob.size >= file.size) return file;
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return file;
    }
}

async function addFiles(list) {
    const files = Array.from(list).filter((f) => f.type.startsWith('image/'));
    const skippedType = list.length - files.length;
    const free = MAX_PHOTOS - form.photos.length - preparing.value;
    const take = files.slice(0, Math.max(0, free));
    if (skippedType) toast('Тек сурет файлдарын таңдаңыз (JPG, PNG, WEBP).', 'bad');
    if (files.length > take.length) toast(`Ең көбі ${MAX_PHOTOS} фото. Артығы қосылмады.`, 'bad');
    preparing.value += take.length;
    for (const f of take) {
        const small = await shrink(f);
        preparing.value--;
        form.photos.push(small);
        previews.value.push(URL.createObjectURL(small));
    }
    form.clearErrors();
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
    form.post('/projects', {
        forceFormData: true,
        onError: () => toast('Форманы тексеріңіз: кейбір өрістер толтырылмаған.', 'bad'),
    });
}

const photoErrors = computed(() => [...new Set(Object.entries(form.errors).filter(([k]) => k.startsWith('photos')).map(([, v]) => v))]);
const canSubmit = computed(() => !form.processing && !preparing.value && form.title.trim() && form.script.trim().length >= 10 && form.photos.length);
const stats = computed(() => ({
    total: props.projects.length,
    running: props.projects.filter((p) => p.status === 'running').length,
    videos: props.projects.reduce((n, p) => n + p.videos, 0),
}));
const percent = (p) => (p.scenes ? Math.round((p.videos / p.scenes) * 100) : p.status === 'completed' ? 100 : 0);

// Жұмыс істеп тұрған жобалар болса, тізімді жаңартып тұру.
let timer;
onMounted(() => {
    timer = setInterval(() => {
        if (props.projects.some((p) => p.status === 'running')) router.reload({ only: ['projects'] });
    }, 5000);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    previews.value.forEach((u) => URL.revokeObjectURL(u));
});
</script>

<template>
    <Head title="Жобалар" />
    <TopBar />

    <main class="container page">
        <section class="intro">
            <div>
                <h1>Сценарий мен фотодан — дайын видео</h1>
                <p class="muted">Сценарий жазып, 1–10 фото жүктеңіз. 7 агент сценарийді кадрларға бөліп, суреттерді жақсартады, промпт жазып, әр кадрдың видеосын жасайды және тексереді.</p>
            </div>
            <div class="stats">
                <div class="stat"><b>{{ stats.total }}</b><span>жоба</span></div>
                <div class="stat"><b>{{ stats.running }}</b><span>жұмыста</span></div>
                <div class="stat"><b>{{ stats.videos }}</b><span>дайын кадр</span></div>
            </div>
        </section>

        <div v-if="!studio.configured && !studio.fake" class="banner warn">
            <Icon name="alert" :size="20" />
            <div>
                <b>API кілті орнатылмаған.</b> <code>.env</code> файлына
                <template v-for="(k, i) in studio.missing" :key="k"><span v-if="i">, </span><code>{{ k }}=...</code></template>
                жазып, start.bat-ты қайта іске қосыңыз. Мәтін мен суретті OpenAI, видеоны Gemini жасайды.
                Кілтсіз тексеру үшін <code>STUDIO_FAKE_AI=true</code> (демо-режим) қойыңыз.
            </div>
        </div>

        <!-- Жаңа жоба -->
        <section class="card new-project">
            <div class="section-head">
                <h2><Icon name="plus" :size="18" /> Жаңа жоба</h2>
            </div>
            <form class="new-grid" novalidate @submit.prevent="submit">
                <div class="step">
                    <div class="step-head"><span class="step-num">1</span><b>Атауы мен сценарий</b></div>
                    <label class="field">
                        <span>Жоба атауы</span>
                        <input v-model="form.title" type="text" placeholder="Мысалы: Таудағы таң" maxlength="150" autocomplete="off" />
                        <span v-if="form.errors.title" class="error">{{ form.errors.title }}</span>
                    </label>
                    <label class="field">
                        <span>Сценарий</span>
                        <span class="hint">Қысқаша жазсаңыз да болады: Сценарист агенті толықтырып, кадрларға бөледі.</span>
                        <textarea v-model="form.script" rows="9" maxlength="20000" placeholder="Кейіпкер кім, не болады, қай жерде, қандай көңіл-күй…"></textarea>
                        <span class="field-foot">
                            <span v-if="form.errors.script" class="error">{{ form.errors.script }}</span>
                            <span class="faint small counter">{{ form.script.length }} / 20 000</span>
                        </span>
                    </label>
                </div>

                <div class="step">
                    <div class="step-head"><span class="step-num">2</span><b>Фотолар</b><span class="faint small">{{ form.photos.length }}/{{ MAX_PHOTOS }}</span></div>
                    <p class="hint">Кейіпкерлердің анық фотолары. Фото-агент сапасын көтеріп, алды, жаны және арты ракурстарын жасайды.</p>
                    <button type="button" class="dropzone" :class="{ over, full: form.photos.length >= MAX_PHOTOS }"
                            :disabled="form.photos.length >= MAX_PHOTOS"
                            @click="fileInput.click()" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="onDrop">
                        <span class="dz-icon"><Icon name="upload" :size="22" /></span>
                        <b>{{ form.photos.length >= MAX_PHOTOS ? 'Фото саны толды' : 'Фото таңдау' }}</b>
                        <span class="small muted">Осында сүйреңіз немесе басыңыз · JPG, PNG, WEBP</span>
                    </button>
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,image/*" multiple hidden
                           @change="addFiles($event.target.files); $event.target.value = ''" />
                    <div v-if="previews.length || preparing" class="thumbs">
                        <div v-for="(src, i) in previews" :key="src" class="thumb">
                            <img :src="src" alt="" @click="openImage(src)" />
                            <span class="n">#{{ i + 1 }}</span>
                            <button type="button" class="x" :aria-label="`${i + 1}-фотоны алып тастау`" @click="removePhoto(i)"><Icon name="x" :size="14" /></button>
                        </div>
                        <div v-for="n in preparing" :key="'prep' + n" class="thumb loading"><span class="spinner xs"></span></div>
                    </div>
                    <span v-for="e in photoErrors" :key="e" class="error">{{ e }}</span>
                </div>

                <div class="step">
                    <div class="step-head"><span class="step-num">3</span><b>Баптаулар</b></div>
                    <div class="options">
                        <div class="field">
                            <span>Пішім</span>
                            <div class="seg">
                                <button type="button" :class="{ on: form.aspect_ratio === '16:9' }" @click="form.aspect_ratio = '16:9'">
                                    <i class="ratio wide"></i> 16:9 <small>көлденең</small>
                                </button>
                                <button type="button" :class="{ on: form.aspect_ratio === '9:16' }" @click="form.aspect_ratio = '9:16'">
                                    <i class="ratio tall"></i> 9:16 <small>тік</small>
                                </button>
                            </div>
                        </div>
                        <div class="field">
                            <span>Сапа</span>
                            <div class="seg">
                                <button type="button" :class="{ on: form.resolution === '720p' }" @click="form.resolution = '720p'">720p</button>
                                <button type="button" :class="{ on: form.resolution === '1080p' }" @click="form.resolution = '1080p'">1080p</button>
                            </div>
                        </div>
                    </div>
                    <label class="switch">
                        <input v-model="form.autostart" type="checkbox" />
                        <span>Құрған соң агенттерді бірден іске қосу</span>
                    </label>

                    <button class="btn primary lg submit" type="submit" :disabled="!canSubmit">
                        <span v-if="form.processing" class="spinner xs light"></span>
                        <Icon v-else name="sparkles" :size="17" />
                        {{ form.processing ? (form.progress ? `Жүктелуде… ${form.progress.percentage}%` : 'Жүктелуде…') : 'Жобаны құру' }}
                    </button>
                    <p v-if="!canSubmit && !form.processing" class="small faint">
                        Құру үшін атауды, кемінде 10 таңбалы сценарийді және кемінде 1 фотоны енгізіңіз.
                    </p>
                </div>
            </form>
        </section>

        <!-- Жобалар -->
        <section class="section">
            <div class="section-head">
                <h2>Жобалар</h2>
                <span class="count-badge">{{ projects.length }}</span>
            </div>
            <div v-if="!projects.length" class="empty card">
                <Icon name="film" :size="30" />
                <p>Әзірге жоба жоқ. Жоғарыдағы формадан алғашқы жобаңызды құрыңыз.</p>
            </div>
            <div class="projects">
                <Link v-for="p in projects" :key="p.id" :href="`/projects/${p.id}`" class="project-card">
                    <div class="cover" :style="p.cover ? { backgroundImage: `url('${p.cover}')` } : {}">
                        <Icon v-if="!p.cover" name="film" :size="30" />
                        <Pill :map="projectStatus" :value="p.status" class="on-cover" />
                    </div>
                    <div class="body">
                        <h3>{{ p.title }}</h3>
                        <div class="small muted">{{ p.created_at }} · {{ p.videos }}/{{ p.scenes }} кадр дайын</div>
                        <div class="bar" :class="{ live: p.status === 'running' }"><i :style="{ width: percent(p) + '%' }"></i></div>
                        <div v-if="p.status === 'running' && p.current_task" class="small tone-work clamp-1"><span class="spinner xs"></span> {{ p.current_task }}</div>
                    </div>
                </Link>
            </div>
        </section>
    </main>

    <Overlays />
</template>
