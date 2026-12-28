<script setup>
import { SAMPLE_RUN_CLASS } from '@/Support/printing/sampleData';

/**
 * Prints a text of the preview with its sample data marked.
 *
 * The runs arrive already resolved (see `sampleData.js`): the ones flagged as
 * sample come painted in the violet of the sample data, so the merchant sees at
 * a glance which part of the paper is only an example. Literal text and the
 * real records of the branch print untouched.
 */
defineProps({
    runs: { type: Array, default: () => [] },
});
</script>

<template>
    <template v-for="(run, index) in runs" :key="index"><span v-if="run.sample" :class="SAMPLE_RUN_CLASS">{{ run.text }}</span><template v-else>{{ run.text }}</template></template>
</template>
