<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';

/**
 * Help center landing page: every module that currently has documentation or
 * videos. Contents are managed from Admin → Centro de ayuda and Admin → Videos.
 */
const props = defineProps({
    modules: { type: Array, default: () => [] },
});

const page = usePage();
// Support channels come from config/support.php through HandleInertiaRequests.
const support = computed(() => page.props.support ?? {});
const emailUrl = computed(() => (support.value.email ? `mailto:${support.value.email}` : null));
const whatsappUrl = computed(() => support.value.whatsapp_url ?? null);
const whatsappLabel = computed(() => support.value.whatsapp_label ?? 'WhatsApp');

const search = ref('');

const filteredModules = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) return props.modules;

    return props.modules.filter((module) => {
        const haystack = [
            module.label,
            module.description,
            ...module.articles.map((article) => `${article.title} ${article.excerpt ?? ''}`),
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return haystack.includes(term);
    });
});
</script>

<template>
    <Head title="Centro de ayuda" />

    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-5 p-4 md:p-6 lg:p-8">
            <header
                class="flex flex-col gap-4 rounded-3xl border border-gray-200 bg-white p-5 md:flex-row md:items-center md:justify-between md:p-6 dark:border-[#3a3a3a] dark:bg-[#232323]">
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent-orange-soft text-accent-orange-strong">
                        <i class="pi pi-question-circle !text-xl" aria-hidden="true"></i>
                    </div>

                    <div class="min-w-0">
                        <h1 class="m-0 text-3xl font-light tracking-tight text-gray-900 md:text-4xl dark:text-white">
                            Centro de ayuda
                        </h1>
                        <p class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Videotutoriales y guías paso a paso por módulo. Aprende a registrar y administrar tu
                            información.
                        </p>
                    </div>
                </div>
            </header>

            <FormSectionCard title="Módulos" description="Elige un módulo para ver sus guías y videotutoriales.">
                <IconField iconPosition="left" class="w-full">
                    <InputIcon class="pi pi-search !text-sm" />
                    <InputText v-model="search" placeholder="Buscar una guía o un módulo..." fluid />
                </IconField>

                <div v-if="filteredModules.length > 0" class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <Link v-for="module in filteredModules" :key="module.key" :href="route('help-center.show', module.key)"
                        class="group flex flex-col gap-3 rounded-2xl border border-gray-200 p-4 no-underline transition-colors hover:border-accent-orange dark:border-[#3a3a3a]">
                        <div class="flex items-start gap-3">
                            <div
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-gray-200 bg-gray-50 text-gray-500 dark:border-[#3a3a3a] dark:bg-[#1a1a1a]">
                                <i :class="`pi ${module.icon} !text-sm`" aria-hidden="true"></i>
                            </div>
                            <div class="min-w-0">
                                <h3 class="m-0 truncate text-base font-semibold text-gray-900 dark:text-white">
                                    {{ module.label }}
                                </h3>
                                <p v-if="module.description" class="m-0 mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ module.description }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="mt-auto flex items-center gap-4 text-2xs font-bold uppercase tracking-widest text-gray-500">
                            <span class="flex items-center gap-1.5">
                                <i class="pi pi-video !text-xs text-gray-400" aria-hidden="true"></i>
                                {{ module.videos_count }} {{ module.videos_count === 1 ? 'video' : 'videos' }}
                            </span>
                            <span class="flex items-center gap-1.5">
                                <i class="pi pi-file-edit !text-xs text-gray-400" aria-hidden="true"></i>
                                {{ module.articles_count }} {{ module.articles_count === 1 ? 'guía' : 'guías' }}
                            </span>
                            <i class="pi pi-arrow-right !text-2xs ml-auto text-gray-400 transition-colors group-hover:text-accent-orange-strong"
                                aria-hidden="true"></i>
                        </div>
                    </Link>
                </div>

                <div v-else-if="modules.length === 0"
                    class="mt-4 flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-gray-200 py-12 text-center dark:border-[#3a3a3a]">
                    <i class="pi pi-book !text-3xl text-gray-400" aria-hidden="true"></i>
                    <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">
                        Todavía no hay documentación disponible
                    </p>
                    <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                        Pronto publicaremos guías y videos de los módulos.
                    </p>
                </div>

                <div v-else
                    class="mt-4 flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-gray-200 py-12 text-center dark:border-[#3a3a3a]">
                    <i class="pi pi-search !text-3xl text-gray-400" aria-hidden="true"></i>
                    <p class="m-0 text-sm font-semibold text-gray-900 dark:text-white">
                        Sin resultados para "{{ search }}"
                    </p>
                    <p class="m-0 text-sm text-gray-500 dark:text-gray-400">
                        Intenta con otro término o revisa los módulos disponibles.
                    </p>
                </div>
            </FormSectionCard>

            <FormSectionCard v-if="emailUrl || whatsappUrl" title="¿No encuentras lo que buscas?"
                description="Escríbenos y con gusto te ayudamos.">
                <div class="flex flex-col gap-2 sm:flex-row">
                    <Button v-if="emailUrl" as="a" :href="emailUrl" label="Escríbenos por correo" icon="pi pi-envelope"
                        severity="secondary" outlined class="w-full !rounded-full sm:w-auto" />
                    <Button v-if="whatsappUrl" as="a" :href="whatsappUrl" target="_blank" rel="noopener noreferrer"
                        :label="whatsappLabel" icon="pi pi-whatsapp" class="w-full !rounded-full sm:w-auto" />
                </div>
            </FormSectionCard>
        </div>
    </AppLayout>
</template>