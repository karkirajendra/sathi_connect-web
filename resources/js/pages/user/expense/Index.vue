<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import FormField from '../../../components/ui/FormField.vue';
import Modal from '../../../components/ui/Modal.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import { useSubmit } from '../../../composables/useForm';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, errorMessage, getData, USER } from '../../../services/api';
import type { Activity, Member, SharedProps } from '../../../types/domain';
import { formatDate, formatMoney, toMinor } from '../../../utils/format';

defineOptions({ layout: UserLayout });

interface Expense {
    id: number; title: string; amount_minor: number; currency: string; paid_by_user_id: number; created_by_user_id: number;
    status: 'active' | 'voided'; shares: { user_id: number; amount_minor: number }[]; incurred_at: string; voided_at: string | null;
}
interface Ledger { currency: string; frozen: boolean; balances: { user_id: number; balance_minor: number }[]; expenses: Expense[] }
interface Settlement { id: number; from_user_id: number; to_user_id: number; amount_minor: number; status: 'proposed' | 'confirmed' | 'cancelled'; confirmed_at: string | null }
interface Suggestion { from: number; to: number; amount: number }

const props = defineProps<{ id: number }>();
const page = usePage<SharedProps>();
const me = computed(() => page.props.currentUser?.id ?? 0);
const toast = useToast();
const base = `${USER}/activities/${props.id}`;

const activity = useResource(() => getData<Activity>(base));
const members = useResource(() => getData<Member[]>(`${base}/members`));
const ledger = useResource(() => getData<Ledger>(`${base}/expenses`));
const suggestions = useResource(() => getData<Suggestion[]>(`${base}/settlement-suggestions`));
const settlements = useResource(() => getData<Settlement[]>(`${base}/settlements`));

const people = computed(() => (members.data.value ?? []).filter((m) => m.status === 'active').map((m) => m.user));
const name = (id: number) => (id === me.value ? 'You' : members.data.value?.find((m) => m.user.id === id)?.user.display_name ?? `Member #${id}`);

async function refreshAll(): Promise<void> {
    await Promise.all([ledger.reload(), suggestions.reload(), settlements.reload()]);
}

// Add expense
const addOpen = ref(false);
const draft = reactive({ title: '', amount: '', paid_by: 0, split: 'equal' as 'equal' | 'custom', participants: [] as number[], custom: {} as Record<number, string>, consent: false });
const add = useSubmit();
function openAdd(): void {
    Object.assign(draft, { title: '', amount: '', paid_by: me.value, split: 'equal', participants: people.value.map((p) => p.id), custom: {}, consent: false });
    add.clear();
    addOpen.value = true;
}
async function saveExpense(): Promise<void> {
    const body: Record<string, unknown> = {
        title: draft.title.trim(),
        amount_minor: toMinor(draft.amount),
        paid_by_user_id: draft.paid_by,
        consent_confirmed: draft.consent,
    };
    if (draft.split === 'equal') body.participant_ids = draft.participants;
    else body.shares = Object.entries(draft.custom).filter(([, v]) => v !== '').map(([id, v]) => ({ user_id: Number(id), amount_minor: toMinor(v) }));
    await add.run(() => api.post(`${base}/expenses`, body));
    if (!add.error.value) {
        addOpen.value = false;
        toast.success('Expense added.');
        await refreshAll();
    }
}

async function voidExpense(expense: Expense): Promise<void> {
    try {
        await api.post(`${base}/expenses/${expense.id}/void`);
        toast.info('Expense voided.');
        await refreshAll();
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}

// Settlements
const settleOpen = ref(false);
const settle = reactive({ to: 0, amount: '' });
const settleSubmit = useSubmit();
function openSettle(to: number, amountMinor: number): void {
    Object.assign(settle, { to, amount: String(amountMinor / 100) });
    settleSubmit.clear();
    settleOpen.value = true;
}
async function recordSettlement(): Promise<void> {
    await settleSubmit.run(() => api.post(`${base}/settlements`, { to_user_id: settle.to, amount_minor: toMinor(settle.amount) }));
    if (!settleSubmit.error.value) {
        settleOpen.value = false;
        toast.success('Payment recorded. The receiver needs to confirm it.');
        await refreshAll();
    }
}
async function settlementAction(s: Settlement, action: 'confirm' | 'cancel'): Promise<void> {
    try {
        await api.post(`${base}/settlements/${s.id}/${action}`);
        toast.success(action === 'confirm' ? 'Payment confirmed.' : 'Payment record cancelled.');
        await refreshAll();
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}
</script>

<template>
    <Head title="Shared expenses" />
    <main class="page">
        <PageHeader
            :title="activity.data.value ? `Expenses · ${activity.data.value.title}` : 'Shared expenses'"
            subtitle="A shared record of who paid what. Nothing here moves money — settle in person or however you agree."
            :back="`/app/activities/${props.id}`"
            back-label="Back to trip"
        >
            <template #actions>
                <button v-if="ledger.data.value && !ledger.data.value.frozen" type="button" class="btn btn-primary" @click="openAdd">Add expense</button>
            </template>
        </PageHeader>

        <StateBlock :rows="4"
            :loading="ledger.loading.value"
            :error="ledger.notFound.value ? 'Expenses are only available to members of this trip.' : ledger.errorCode.value === 'EXPENSES_NOT_AVAILABLE' ? 'Shared expenses are available for trips only.' : ledger.error.value"
            @retry="ledger.reload"
        >
            <template v-if="ledger.data.value">
                <AlertBox v-if="ledger.data.value.frozen" tone="info" class="mb-6">The ledger is frozen because a payment was recorded. Expenses can no longer be added or voided.</AlertBox>

                <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <section class="card">
                        <h2 class="section-title border-b border-stone-100 px-5 py-4">Expenses</h2>
                        <p v-if="!ledger.data.value.expenses.length" class="px-5 py-8 text-center text-sm text-stone-500">No expenses yet.</p>
                        <ul class="divide-y divide-stone-100">
                            <li v-for="expense in ledger.data.value.expenses" :key="expense.id" class="px-5 py-4" :class="{ 'opacity-60': expense.status === 'voided' }">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p class="font-medium text-stone-900" :class="{ 'line-through': expense.status === 'voided' }">{{ expense.title }}</p>
                                        <p class="text-xs text-stone-500">Paid by {{ name(expense.paid_by_user_id) }} · {{ formatDate(expense.incurred_at) }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-semibold text-stone-900">{{ formatMoney(expense.amount_minor, expense.currency) }}</p>
                                        <StatusBadge v-if="expense.status === 'voided'" status="voided" />
                                        <button
                                            v-else-if="expense.created_by_user_id === me && !ledger.data.value.frozen"
                                            type="button"
                                            class="text-xs text-rose-700 hover:underline"
                                            @click="voidExpense(expense)"
                                        >Void</button>
                                    </div>
                                </div>
                                <p class="mt-1.5 text-xs text-stone-500">
                                    Split: <span v-for="(share, i) in expense.shares" :key="share.user_id">{{ name(share.user_id) }} {{ formatMoney(share.amount_minor, '') }}{{ i < expense.shares.length - 1 ? ', ' : '' }}</span>
                                </p>
                            </li>
                        </ul>
                    </section>

                    <div class="space-y-6">
                        <section class="card card-body">
                            <h2 class="section-title mb-3">Balances</h2>
                            <ul class="space-y-2 text-sm">
                                <li v-for="b in ledger.data.value.balances" :key="b.user_id" class="flex justify-between">
                                    <span>{{ name(b.user_id) }}</span>
                                    <span :class="b.balance_minor > 0 ? 'text-emerald-700' : b.balance_minor < 0 ? 'text-rose-700' : 'text-stone-500'">
                                        {{ b.balance_minor > 0 ? 'is owed ' : b.balance_minor < 0 ? 'owes ' : '' }}{{ formatMoney(Math.abs(b.balance_minor), ledger.data.value.currency) }}
                                    </span>
                                </li>
                            </ul>
                        </section>

                        <section class="card card-body">
                            <h2 class="section-title">Suggested settlement</h2>
                            <p class="hint mb-3">Fewest payments to even out (greedy algorithm).</p>
                            <p v-if="!suggestions.data.value?.length" class="text-sm text-stone-500">Everyone is settled up.</p>
                            <ul class="space-y-2 text-sm">
                                <li v-for="(s, i) in suggestions.data.value" :key="i" class="flex items-center justify-between gap-2">
                                    <span>{{ name(s.from) }} → {{ name(s.to) }} <strong>{{ formatMoney(s.amount, ledger.data.value.currency) }}</strong></span>
                                    <button v-if="s.from === me" type="button" class="btn btn-secondary btn-sm" @click="openSettle(s.to, s.amount)">I paid</button>
                                </li>
                            </ul>
                        </section>

                        <section class="card card-body">
                            <h2 class="section-title mb-3">Recorded payments</h2>
                            <p v-if="!settlements.data.value?.length" class="text-sm text-stone-500">None yet.</p>
                            <ul class="space-y-3 text-sm">
                                <li v-for="s in settlements.data.value" :key="s.id">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>{{ name(s.from_user_id) }} → {{ name(s.to_user_id) }} {{ formatMoney(s.amount_minor, ledger.data.value.currency) }}</span>
                                        <StatusBadge :status="s.status" />
                                    </div>
                                    <div v-if="s.status === 'proposed'" class="mt-1.5 flex gap-2">
                                        <button v-if="s.to_user_id === me" type="button" class="btn btn-primary btn-sm" @click="settlementAction(s, 'confirm')">Confirm received</button>
                                        <button v-if="s.to_user_id === me || s.from_user_id === me" type="button" class="btn btn-ghost btn-sm" @click="settlementAction(s, 'cancel')">Cancel</button>
                                    </div>
                                </li>
                            </ul>
                        </section>
                    </div>
                </div>
            </template>
        </StateBlock>

        <Modal :open="addOpen" title="Add an expense" size="lg" @close="addOpen = false">
            <form id="expense-form" class="space-y-4" @submit.prevent="saveExpense">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="What was it?" for="ex-title" :error="add.fieldErrors.title">
                        <input id="ex-title" v-model="draft.title" class="input" maxlength="150" placeholder="e.g. Jeep to Nagarkot" />
                    </FormField>
                    <FormField label="Amount (NPR)" for="ex-amount" :error="add.fieldErrors.amount_minor">
                        <input id="ex-amount" v-model="draft.amount" type="number" min="0.01" step="0.01" class="input" />
                    </FormField>
                    <FormField label="Paid by" for="ex-payer" :error="add.fieldErrors.paid_by_user_id">
                        <select id="ex-payer" v-model.number="draft.paid_by" class="input">
                            <option v-for="p in people" :key="p.id" :value="p.id">{{ name(p.id) }}</option>
                        </select>
                    </FormField>
                    <FormField label="Split" for="ex-split">
                        <select id="ex-split" v-model="draft.split" class="input">
                            <option value="equal">Equally</option>
                            <option value="custom">Custom amounts</option>
                        </select>
                    </FormField>
                </div>
                <fieldset v-if="draft.split === 'equal'">
                    <legend class="label">Split between</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label v-for="p in people" :key="p.id" class="flex items-center gap-2 text-sm"><input v-model="draft.participants" type="checkbox" class="checkbox" :value="p.id" /> {{ name(p.id) }}</label>
                    </div>
                </fieldset>
                <fieldset v-else>
                    <legend class="label">Each person's share (must add up to the total)</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label v-for="p in people" :key="p.id" class="flex items-center justify-between gap-2 text-sm">
                            {{ name(p.id) }}
                            <input v-model="draft.custom[p.id]" type="number" min="0" step="0.01" class="input w-32" />
                        </label>
                    </div>
                </fieldset>
                <p v-if="add.under('shares') || add.under('participant_ids')" class="field-error">{{ add.under('shares') ?? add.under('participant_ids') }}</p>
                <label class="flex items-start gap-3 rounded-xl bg-stone-50 p-3 text-sm">
                    <input v-model="draft.consent" type="checkbox" class="checkbox mt-0.5" />
                    <span>Everyone included agreed to share this cost.</span>
                </label>
                <AlertBox v-if="add.error.value" tone="error">{{ add.error.value }}</AlertBox>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="addOpen = false">Cancel</button>
                <button type="submit" form="expense-form" class="btn btn-primary" :disabled="add.busy.value || !draft.consent || !draft.title || !draft.amount">Add expense</button>
            </template>
        </Modal>

        <Modal :open="settleOpen" title="Record a payment" @close="settleOpen = false">
            <form id="settle-form" class="space-y-4" @submit.prevent="recordSettlement">
                <p class="text-sm text-stone-600">Record money you've already given to {{ name(settle.to) }}. They'll be asked to confirm.</p>
                <FormField label="Amount (NPR)" for="st-amount" :error="settleSubmit.fieldErrors.amount_minor">
                    <input id="st-amount" v-model="settle.amount" type="number" min="0.01" step="0.01" class="input" />
                </FormField>
                <AlertBox v-if="settleSubmit.error.value" tone="error">{{ settleSubmit.error.value }}</AlertBox>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="settleOpen = false">Cancel</button>
                <button type="submit" form="settle-form" class="btn btn-primary" :disabled="settleSubmit.busy.value">Record payment</button>
            </template>
        </Modal>
        <p class="sr-only"><Link href="/app/my-activities">My activities</Link></p>
    </main>
</template>
