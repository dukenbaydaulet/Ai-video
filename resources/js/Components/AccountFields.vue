<script setup>
import { formatPhone } from './phone.js';
const props = defineProps({ form: Object, creating: Boolean, editing: Boolean });
function updatePhone(event) {
    const formatted = formatPhone(event.target.value);
    props.form.phone = formatted;
    event.target.value = formatted;
}
</script>
<template>
    <label class="account-field">Телефон нөмірі
        <input type="tel" :value="form.phone" @input="updatePhone" placeholder="+7 (___) ___-__-__" autocomplete="tel" required />
        <small v-if="form.errors.phone" role="alert">{{ form.errors.phone }}</small>
    </label>
    <label class="account-field">Құпиясөз
        <input v-model="form.password" type="password" minlength="4" maxlength="72" :autocomplete="creating || editing ? 'new-password' : 'current-password'" :required="!editing" />
        <span v-if="editing">Өзгерту үшін жаңа құпиясөз енгізіңіз (кемінде 4 таңба).</span>
        <span v-if="creating">Кемінде 4 таңба</span>
        <small v-if="form.errors.password" role="alert">{{ form.errors.password }}</small>
    </label>
</template>
