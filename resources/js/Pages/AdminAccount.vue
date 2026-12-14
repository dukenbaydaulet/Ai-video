<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../Components/AdminLayout.vue';
import AccountFields from '../Components/AccountFields.vue';
import { formatPhone } from '../Components/phone.js';
const props = defineProps({ account: Object });
const title = props.account ? 'Аккаунтты өңдеу' : 'Жаңа аккаунт';
const form = useForm({
    name: props.account?.name ?? '',
    phone: formatPhone(props.account?.phone),
    password: '',
    role: props.account?.is_admin ? 'admin' : 'user',
});
function save() {
    if (props.account) form.put('/admin/users/' + props.account.id);
    else form.post('/admin/users');
}
</script>
<template>
    <Head :title="title" />
    <AdminLayout>
        <Link href="/admin">← Қолданушылар</Link>
        <h1>{{ title }}</h1>
        <form class="account-card" @submit.prevent="save">
            <label class="account-field">Аты-жөні
                <input v-model="form.name" required maxlength="255" autocomplete="off" />
                <small v-if="form.errors.name" role="alert">{{ form.errors.name }}</small>
            </label>
            <AccountFields :form="form" :creating="!account" :editing="!!account" />
            <fieldset><legend>Аккаунт рөлі</legend>
                <label><input v-model="form.role" type="radio" value="user" /> Қолданушы</label>
                <label><input v-model="form.role" type="radio" value="admin" /> Әкімші</label>
                <small v-if="form.errors.role" role="alert">{{ form.errors.role }}</small>
            </fieldset>
            <button class="account-submit" :disabled="form.processing">{{ account ? 'Сақтау' : 'Аккаунт қосу' }}</button>
        </form>
    </AdminLayout>
</template>
<style scoped>
form { max-width: 560px; }
fieldset { border: 0; padding: 10px 0; margin: 0 0 18px; }
fieldset label { margin-right: 16px; }
</style>
