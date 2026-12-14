<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '../Components/AdminLayout.vue';
import { formatPhone } from '../Components/phone.js';
defineProps({ users: Array });
</script>
<template>
    <Head title="Қолданушылар" />
    <AdminLayout>
        <header class="accounts-heading"><h1>Қолданушылар</h1>
            <Link href="/admin/users/create" class="account-submit add-account">+ Қосу</Link>
        </header>
        <p v-if="$page.props.flash.success" role="status">{{ $page.props.flash.success }}</p>
        <section class="account-card accounts-list">
            <table><thead><tr><th>Аты-жөні</th><th>Телефон нөмірі</th><th>Рөл</th><th>Әрекет</th></tr></thead>
                <tbody><tr v-for="user in users" :key="user.id">
                    <td>{{ user.name || 'Аты-жөні енгізілмеген' }}</td><td>{{ formatPhone(user.phone) }}</td>
                    <td>{{ user.is_admin ? 'Әкімші' : 'Қолданушы' }}</td>
                    <td><Link :href="'/admin/users/' + user.id + '/edit'">Өңдеу</Link></td>
                </tr></tbody>
            </table>
        </section>
    </AdminLayout>
</template>
<style scoped>
.accounts-heading { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.add-account { width: auto; white-space: nowrap; text-decoration: none; }
.accounts-list { overflow-x: auto; padding: clamp(14px, 3vw, 32px); }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: 14px 10px; border-bottom: 1px solid var(--line); }
th { color: var(--muted); }
td:nth-child(2) { white-space: nowrap; }
</style>
