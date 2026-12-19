<script setup>
import { computed, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import TutorialVideoList from '@/Components/HelpCenter/TutorialVideoList.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

/**
 * Documentation of one module: videos grouped by section plus written guides.
 */
const props = defineProps({
    module: { type: Object, required: true },
});

const totalVideos = computed(() => props.module.videos.reduce((total, section) => total + section.videos.length, 0));

const formatDate = (value) => {
    if (!value) return null;

    return new Date(value).toLocaleDateString('es-MX', { day: '2-digit', month: 'long', year: 'numeric' });
};

/**
 * Links sent by the AI agent end with #guide-{id}. Inertia resets the scroll
 * position after navigating, so wait a moment before jumping to the guide.
 */
onMounted(() => {
    if (!window.location.hash) return;

    setTimeout(() => {
        document.getElementById(window.location.hash.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 200);
});
</script>

<template>
    <Head :title="`${module.label} · Centro de ayuda`" />

    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-5 p-4 md:p-6 lg:p-8">
            <header
                class="flex flex-col gap-4 rounded-3xl border border-gray-200 bg-white p-5 md:flex-row md:items-center md:justify-between md:p-6 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-orange-soft text-accent-orange-strong">
                        <i :class="`pi ${module.icon} !text-xl`" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0">
                        <h1 class="m-0 text-3xl font-light tracking-tight text-gray-900 md:text-4xl dark:text-white">
                            {{ module.label }}
                        </h1>
                        <p v-if="module.description" class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ module.description }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 md:shrink-0">
                    <div class="flex items-center gap-4 text-2xs font-bold uppercase tracking-widest text-gray-500">
                        <span class="flex items-center gap-1.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-accent-green-strong"></span>
                            {{ totalVideos }} {{ totalVideos === 1 ? 'video' : 'videos' }}
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-accent-orange"></span>
                            {{ module.articles_count }} {{ module.articles_count === 1 ? 'guía' : 'guías' }}
                        </span>
                    </div>

                    <Link :href="route('help-center.index')"
                        class="flex items-center gap-2 text-sm font-semibold text-gray-600 no-underline transition-colors hover:text-accent-orange-strong dark:text-gray-400">
                        <i class="pi pi-arrow-left !text-xs" aria-hidden="true"></i>
                        Centro de ayuda
                    </Link>
                </div>
            </header>

            <FormSectionCard v-if="totalVideos > 0" title="Videotutoriales"
                description="Reproduce los videos para ver el flujo completo dentro del sistema.">
                <TutorialVideoList :sections="module.videos" />
            </FormSectionCard>

            <FormSectionCard v-for="(article, index) in module.articles" :id="`guide-${article.id}`" :key="article.id"
                class="scroll-mt-24" :title="article.title" :description="article.excerpt">
                <p class="m-0 text-2xs font-bold uppercase tracking-widest text-gray-500">
                    Guía {{ index + 1 }}
                    <template v-if="article.updated_at"> · actualizada el {{ formatDate(article.updated_at) }}</template>
                </p>

                <div
                    class="prose prose-sm mt-3 max-w-none text-gray-700 dark:prose-invert dark:text-gray-300 prose-headings:font-medium prose-headings:tracking-tight prose-a:text-accent-orange"
                    v-html="article.content"></div>
            </FormSectionCard>

            <FormSectionCard v-if="module.articles.length === 0 && totalVideos === 0" title="Contenido en preparación"
                description="Este módulo todavía no tiene guías ni videos publicados.">
                <div class="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-gray-200 py-12 text-center dark:border-[#3a3a3a]">
                    <i class="pi pi-book !text-3xl text-gray-400" aria-hidden="true"></i>
                    <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">Pronto publicaremos contenido</p>
                    <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                        Vuelve más tarde o revisa los demás módulos del centro de ayuda.
                    </p>
                </div>
            </FormSectionCard>
        </div>
    </AppLayout>
</template>