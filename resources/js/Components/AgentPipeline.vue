<script setup>
import Icon from './Icon.vue';
import Pill from './Pill.vue';
import { agentHints, agentIcons, agentState } from '../ui.js';

defineProps({ agents: Array, active: String });
const emit = defineEmits(['select']);

const percent = (a) => (a.total ? Math.round((a.done / a.total) * 100) : 0);
</script>

<template>
    <ol class="pipeline">
        <li v-for="(a, i) in agents" :key="a.key" class="agent" :class="[a.state, { selected: active === a.key }]">
            <button type="button" class="agent-btn" :title="`${agentHints[a.key]}. Басып, журналды осы агент бойынша сүзіңіз.`" @click="emit('select', a.key)">
                <span class="agent-top">
                    <span class="agent-icon"><Icon :name="agentIcons[a.key]" :size="18" /></span>
                    <span class="agent-step">{{ i + 1 }}</span>
                </span>
                <span class="agent-name">{{ a.name }}</span>
                <Pill :map="agentState" :value="a.state" />
                <span v-if="a.task" class="agent-task">{{ a.task }}</span>
                <span v-else class="agent-count">
                    {{ a.total ? `${a.done} / ${a.total}` : 'Әлі жұмыс жоқ' }}<template v-if="a.note"> · {{ a.note }}</template>
                </span>
                <span class="bar"><i :style="{ width: percent(a) + '%' }"></i></span>
            </button>
        </li>
    </ol>
</template>
