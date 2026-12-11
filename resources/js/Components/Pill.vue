<script setup>
defineProps({ map: Object, value: String });
</script>

<template>
    <span class="pill" :class="'tone-' + (map[value]?.tone || 'muted')">{{ map[value]?.label || value }}</span>
</template>
