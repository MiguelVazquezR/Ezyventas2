<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { format } from 'date-fns';
import AppLayout from '@/Layouts/AppLayout.vue';
import FormActionBar from '@/Components/Forms/FormActionBar.vue';
import ManageExpenseCategoriesModal from '@/Components/ManageExpenseCategoriesModal.vue';
import StartSessionModal from '@/Components/StartSessionModal.vue';
import JoinSessionModal from '@/Components/JoinSessionModal.vue';
import { usePermissions } from '@/Composables';
import ExpenseForm from './Partials/ExpenseForm.vue';

const props = defineProps({
    categories: Array,
    userBankAccounts: Array,
});

const page = usePage();

const { hasPermission } = usePermissions();

// ──────────────────────────────────────
// Cash register session gate
// ──────────────────────────────────────
const activeSession = computed(() => page.props.activeSession);
const joinableSessions = computed(() => page.props.joinableSessions);
const availableCashRegisters = computed(() => page.props.availableCashRegisters);

const isStartSessionModalVisible = ref(false);
const isJoinSessionModalVisible = ref(false);
const sessionModalAwaitingSubmit = ref(false);

const form = useForm({
    folio: '',
    amount: null,
    expense_category_id: null,
    expense_date: new Date(),
    status: 'pagado',
    description: '',
    payment_method: 'efectivo',
    bank_account_id: null,
    take_from_cash_register: false,
    is_external: false,
    cash_register_session_id: null,
});

// Origen del dinero: 'register' | 'external' (efectivo) o 'business' | 'external' (tarjeta/transferencia)
const selectedOrigin = ref('register');

watch(() => form.payment_method, (newMethod) => {
    if (newMethod === 'efectivo') {
        form.bank_account_id = null;
        form.is_external = false;
        form.take_from_cash_register = true;
        selectedOrigin.value = 'register';
    } else {
        form.take_from_cash_register = false;
        form.is_external = false;
        selectedOrigin.value = 'business';
        const favoriteAccount = props.userBankAccounts.find(account =>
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
        const favoriteAccount = props.userBankAccounts.find(account =>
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

// ──────────────────────────────────────
// Submit
// ──────────────────────────────────────
const submit = () => {
    if (!form.take_from_cash_register) {
        postForm();
        return;
    }

    if (activeSession.value) {
        form.cash_register_session_id = activeSession.value.id;
        postForm();
        return;
    }

    sessionModalAwaitingSubmit.value = true;
    isJoinSessionModalVisible.value = joinableSessions.value?.length > 0;
    isStartSessionModalVisible.value = !isJoinSessionModalVisible.value;
};

const postForm = () => {
    form.transform((data) => ({
        ...data,
        expense_date: data.expense_date ? format(data.expense_date, 'yyyy-MM-dd') : null,
    })).post(route('expenses.store'));
};

watch(activeSession, (newSession) => {
    if (newSession && sessionModalAwaitingSubmit.value) {
        sessionModalAwaitingSubmit.value = false;
        submit();
    }
});

const cancel = () => router.visit(route('expenses.index'));
</script>

<template>
    <Head title="Nuevo gasto" />
    <AppLayout>
        <FormActionBar title="Nuevo gasto" :dirty="form.isDirty" :processing="form.processing"
            submit-label="Guardar gasto" @submit="submit" @cancel="cancel" />

        <form class="mx-auto flex max-w-3xl flex-col gap-4 pb-12" @submit.prevent="submit">
            <ExpenseForm :form="form" :categories="localCategories" :bank-accounts="userBankAccounts"
                :can-manage-categories="hasPermission('expenses.manage_categories')"
                v-model:selected-origin="selectedOrigin" @open-categories="showCategoryModal = true" />
        </form>

        <ManageExpenseCategoriesModal v-model:visible="showCategoryModal" @created="handleNewCategory"
            @updated="handleCategoryUpdate" @deleted="handleCategoryDelete" />

        <StartSessionModal v-model:visible="isStartSessionModalVisible" :cash-registers="availableCashRegisters"
            :user-bank-accounts="userBankAccounts" />
        <JoinSessionModal v-model:visible="isJoinSessionModalVisible" :sessions="joinableSessions" />
    </AppLayout>
</template>
