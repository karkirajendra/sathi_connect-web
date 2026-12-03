<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { RiCheckLine } from '@remixicon/vue';
import AvailabilityEditor from '../../components/profile/AvailabilityEditor.vue';
import PreferencesForm from '../../components/profile/PreferencesForm.vue';
import PrivacyForm from '../../components/profile/PrivacyForm.vue';
import ProfileDetailsForm from '../../components/profile/ProfileDetailsForm.vue';
import BrandMark from '../../components/ui/BrandMark.vue';
import StateBlock from '../../components/ui/StateBlock.vue';
import Toaster from '../../components/ui/Toaster.vue';
import { useResource } from '../../composables/useResource';
import { getData, USER } from '../../services/api';
import type { OwnProfile } from '../../types/domain';
import { hardVisit } from '../../utils/navigation';

// Standalone layout: the portal navigation is not useful until the profile exists.
const { data: profile, loading, error, reload } = useResource(() => getData<OwnProfile>(`${USER}/profile`));

const steps = ['About you', 'Interests', 'Availability', 'Privacy'];
const step = ref(0);
const current = computed(() => profile.value);

function next(updated?: OwnProfile): void {
    if (updated) profile.value = updated;
    if (step.value < steps.length - 1) {
        step.value += 1;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        hardVisit('/app/dashboard?welcome=1');
    }
}
</script>

<template>
    <Head title="Set up your profile" />
    <div class="min-h-screen bg-stone-100">
        <header class="border-b border-stone-200 bg-white">
            <div class="mx-auto flex h-16 max-w-3xl items-center px-4 sm:px-6"><BrandMark /></div>
        </header>

        <main class="page-narrow">
            <h1 class="text-2xl font-semibold tracking-tight text-stone-900">Welcome{{ current ? `, ${current.first_name}` : '' }}!</h1>
            <p class="mt-1 text-sm text-stone-500">A few details help us suggest the right people and plans. You can change everything later in Settings.</p>

            <ol class="mt-6 grid grid-cols-4 gap-2" aria-label="Progress">
                <li v-for="(label, index) in steps" :key="label" class="text-center">
                    <span
                        class="mx-auto grid size-8 place-items-center rounded-full text-xs font-semibold"
                        :class="index < step ? 'bg-emerald-700 text-white' : index === step ? 'bg-emerald-100 text-emerald-900 ring-2 ring-emerald-700' : 'bg-stone-200 text-stone-500'"
                        :aria-current="index === step ? 'step' : undefined"
                    >
                        <RiCheckLine v-if="index < step" class="size-4" aria-hidden="true" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <span class="mt-1.5 block text-xs font-medium" :class="index === step ? 'text-stone-900' : 'text-stone-500'">{{ label }}</span>
                </li>
            </ol>

            <section class="card card-body mt-6">
                <StateBlock skeleton="form" :rows="5" :loading="loading" :error="error" @retry="reload">
                    <template v-if="current">
                        <ProfileDetailsForm v-if="step === 0" :profile="current" submit-label="Save and continue" @saved="next" />
                        <PreferencesForm v-else-if="step === 1" :profile="current" submit-label="Save and continue" @saved="next" />
                        <template v-else-if="step === 2">
                            <AvailabilityEditor submit-label="Save and continue" @saved="next()" />
                            <button type="button" class="btn btn-ghost mt-2 w-full" @click="next()">Skip for now</button>
                        </template>
                        <PrivacyForm v-else :profile="current" submit-label="Finish" @saved="next" />
                    </template>
                </StateBlock>
            </section>
        </main>
        <Toaster />
    </div>
</template>
