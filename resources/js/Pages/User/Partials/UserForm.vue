<script setup>
import { ref } from 'vue';
import FormSectionCard from '@/Components/Forms/FormSectionCard.vue';
import DisclosurePills from '@/Components/Forms/DisclosurePills.vue';

/**
 * Shared body for the user create and edit forms. The page owns the payload and
 * the role modals; this component only arranges the fields in one card.
 */
const props = defineProps({
    form: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
    bankAccounts: { type: Array, default: () => [] },
    isEdit: { type: Boolean, default: false },
});

const emit = defineEmits(['create-role', 'show-permissions']);

const openPills = ref([]);

const pills = [{ key: 'password', label: 'Contraseña' }];
</script>

<template>
    <FormSectionCard title="Datos del usuario" description="Identifica al miembro del equipo y su rol.">
        <template #action>
            <div class="flex items-center gap-1">
                <Button type="button" icon="pi pi-plus" severity="secondary" text size="small"
                    aria-label="Crear nuevo rol" v-tooltip.bottom="'Crear nuevo rol'"
                    @click="emit('create-role')" />
                <Button type="button" icon="pi pi-book" severity="secondary" text size="small"
                    aria-label="Ver permisos del rol" v-tooltip.bottom="'Ver permisos del rol'"
                    :disabled="!form.role_id" @click="emit('show-permissions', form.role_id)" />
            </div>
        </template>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
                <label for="user-name" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Nombre completo *
                </label>
                <InputText id="user-name" v-model="form.name" fluid autofocus autocomplete="name"
                    placeholder="Ej: María López" />
                <Message v-if="form.errors.name" severity="error" variant="simple" size="small">
                    {{ form.errors.name }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="user-email" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Correo electrónico *
                </label>
                <InputText id="user-email" v-model="form.email" type="email" fluid autocomplete="off" readonly
                    placeholder="usuario@correo.com" @focus="$event.target.removeAttribute('readonly')" />
                <Message v-if="form.errors.email" severity="error" variant="simple" size="small">
                    {{ form.errors.email }}
                </Message>
            </div>

            <div class="flex min-w-0 flex-col gap-1.5">
                <label for="user-role" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Rol del usuario *
                </label>
                <Select id="user-role" v-model="form.role_id" :options="roles" optionLabel="name" optionValue="id"
                    placeholder="Selecciona un rol" fluid />
                <Message v-if="form.errors.role_id" severity="error" variant="simple" size="small">
                    {{ form.errors.role_id }}
                </Message>
            </div>
        </div>

        <div class="mt-4 flex min-w-0 flex-col gap-1.5">
            <div class="flex items-center gap-2">
                <label for="user-bank-accounts" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    Cuentas bancarias permitidas
                </label>
                <i class="pi pi-info-circle !text-sm text-gray-400 shrink-0" aria-hidden="true"
                    v-tooltip.right="'Son las cuentas que el usuario puede administrar: ver y editar saldo, registrar gastos y pagos.'"></i>
            </div>
            <MultiSelect id="user-bank-accounts" v-model="form.bank_account_ids" :options="bankAccounts"
                optionLabel="account_name" optionValue="id" placeholder="Selecciona las cuentas" display="chip" filter
                fluid>
                <template #option="slotProps">
                    <div class="flex flex-col">
                        <span>{{ slotProps.option.account_name }}</span>
                        <small class="text-xs text-gray-500">{{ slotProps.option.bank_name }}</small>
                    </div>
                </template>
            </MultiSelect>
            <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                Déjalo vacío para que el usuario solo acceda a lo que su rol permita por defecto.
            </p>
            <Message v-if="form.errors.bank_account_ids" severity="error" variant="simple" size="small">
                {{ form.errors.bank_account_ids }}
            </Message>
        </div>

        <DisclosurePills v-model="openPills" :pills="pills" v-slot="{ isOpen }">
            <div v-if="isOpen('password')" class="mt-4 flex flex-col gap-1.5">
                <label for="user-password" class="text-2xs uppercase tracking-widest font-bold text-gray-500 m-0">
                    {{ isEdit ? 'Nueva contraseña' : 'Contraseña *' }}
                </label>
                <Password id="user-password" v-model="form.password" fluid :feedback="false" toggleMask
                    autocomplete="new-password" />
                <p class="text-xs text-gray-500 dark:text-gray-400 m-0">
                    {{ isEdit
                        ? 'Completa el campo solo si deseas cambiar la contraseña.'
                        : 'El usuario podrá cambiarla después desde su perfil.' }}
                </p>
                <Message v-if="form.errors.password" severity="error" variant="simple" size="small">
                    {{ form.errors.password }}
                </Message>
            </div>
        </DisclosurePills>
    </FormSectionCard>
</template>
