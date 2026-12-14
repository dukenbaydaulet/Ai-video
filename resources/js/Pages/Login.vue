<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AccountFields from '../Components/AccountFields.vue';
import Icon from '../Components/Icon.vue';
const form = useForm({ phone: '', password: '' });
</script>
<template>
    <Head title="Кіру" />
    <main class="login-stage">
        <section class="account-card">
            <div class="login-brand"><span class="brand-logo"><Icon name="film" :size="20" /></span> AI Видео Студия</div>
            <h1>Студияға кіру</h1>
            <form @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
                <AccountFields :form="form" />
                <button class="account-submit" :disabled="form.processing">Кіру →</button>
            </form>
        </section>
    </main>
</template>
