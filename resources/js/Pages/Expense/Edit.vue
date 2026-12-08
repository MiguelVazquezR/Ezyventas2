<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import ManageExpenseCategoriesModal from '@/Components/ManageExpenseCategoriesModal.vue';
import { usePermissions } from '@/Composables';
import ExpenseForm from './Partials/ExpenseForm.vue';

const props = defineProps({
    expense: Object,
    categories: Array,
    bankAccounts: Array,
});

const { hasPermission } = usePermissions();

const form = useForm({
    _method: 'PUT',
    folio: props.expense.folio,
    amount: parseFloat(props.expense.amount),
    expense_category_id: props.expense.expense_category_id,
    expense_date: new Date(props.expense.expense_date),
    status: props.expense.status,
    description: props.expense.description,
    payment_method: props.expense.payment_method,
    bank_account_id: props.expense.bank_account_id,
    take_from_cash_register: !!props.expense.session_cash_movement,
    is_external: !!props.expense.is_external,
});

// Origen inicial según los datos del gasto
const selectedOrigin = ref(
    props.expense.payment_method === 'efectivo'
        ? (!!props.expense.session_cash_movement ? 'register' : 'external')
        : (props.expense.is_external ? 'external' : 'business')
);

watch(() => form.payment_method, (newMethod, oldMethod) => {
    if (newMethod === 'efectivo') {
        form.bank_account_id = null;
        form.is_external = false;
        form.take_from_cash_register = true;
        selectedOrigin.value = 'register';
        return;
    }

    form.take_from_cash_register = false;
    form.is_external = false;
    selectedOrigin.value = 'business';

    // Solo auto-seleccionar si el usuario está cambiando a este método
    if (newMethod !== oldMethod && oldMethod !== undefined) {
        const favoriteAccount = props.bankAccounts.find(account =>
            account.branches?.[0]?.pivot?.is_favorite
        );
        form.bank_account_id = favoriteAccount ? favoriteAccount.id : null;
    }
});

watch(selectedOrigin, (origin) => {
    if (form.payment_method === 'efectivo') {
        form.take_from_cash_register = origin === 'register';
        form.is_external = origin !== 'register';
        return;
    }

    if (origin === 'business') {
        form.is_external = false;
        const favoriteAccount = props.bankAccounts.find(account =>
            account.branches?.[0]?.pivot?.is_favorite
        );
        form.bank_account_id = favoriteAccount ? favoriteAccount.id : null;
    } else {
        form.is_external = true;
        form.bank_account_id = null;
    }
});

// ──────────────────────────────────────
// Expense categories (inline management)
// ──────────────────────────────────────
const localCategories = ref([...props.categories]);
const showCategoryModal = ref(false);

const handleNewCategory = (newCategory) => {
    localCategories.value.push(newCategory);
    form.expense_category_id = newCategory.id;
};

const handleCategoryUpdate = (updatedCategory) => {
    const index = localCategories.value.findIndex(category => category.id === updatedCategory.id);
    if (index !== -1) {
        localCategories.value[index] = updatedCategory;
    }
};

const handleCategoryDelete = (deletedCategoryId) => {
    localCategories.value = localCategories.value.filter(category => category.id !== deletedCategoryId);
    if (form.expense_category_id === deletedCategoryId) {
        form.expense_category_id = null;
    }
};

const submit = () => form.put(route('expenses.update', props.expense.id));

const cancel = () => router.visit(route('expenses.index'));
</script>

<template>
    <Head :title="`Editar gasto: ${expense.folio || expense.id}`" />
    <AppLayout>
        <FormActionBar :title="`Editar gasto: ${expense.folio || expense.id}`" :dirty="form.isDirty"
            :processing="form.processing" submit-label="Guardar cambios" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <ExpenseForm :form="form" :categories="localCategories" :bank-accounts="bankAccounts"
                :can-manage-categories="hasPermission('expenses.manage_categories')"
                v-model:selected-origin="selectedOrigin" @open-categories="showCategoryModal = true" />
        </form>

        <ManageExpenseCategoriesModal v-model:visible="showCategoryModal" @created="handleNewCategory"
            @updated="handleCategoryUpdate" @deleted="handleCategoryDelete" />
    </AppLayout>
</template>
