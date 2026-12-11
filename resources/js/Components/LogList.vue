<script setup>
import Icon from './Icon.vue';
import { agentIcons, agentNames } from '../ui.js';

defineProps({ logs: Array, compact: Boolean });
</script>

<template>
    <div class="log" :class="{ compact }">
        <div v-for="l in logs" :key="l.id" class="log-row" :class="'lvl-' + l.level">
            <span class="log-time">{{ l.time }}</span>
            <span class="log-agent"><Icon :name="agentIcons[l.agent] || 'cpu'" :size="14" />{{ agentNames[l.agent] || l.agent }}</span>
            <span class="log-msg">{{ l.message }}</span>
        </div>
    </div>
</template>
