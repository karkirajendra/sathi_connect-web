<script setup lang="ts">
defineProps<{ page: number; lastPage: number; total?: number }>();
defineEmits<{ change: [page: number] }>();
</script>

<template>
    <nav v-if="lastPage > 1" class="mt-6 flex items-center justify-between gap-3 text-sm" aria-label="Pagination">
        <button type="button" class="btn btn-secondary btn-sm" :disabled="page <= 1" @click="$emit('change', page - 1)">Previous</button>
        <span class="text-stone-500">Page {{ page }} of {{ lastPage }}<template v-if="total !== undefined"> · {{ total }} total</template></span>
        <button type="button" class="btn btn-secondary btn-sm" :disabled="page >= lastPage" @click="$emit('change', page + 1)">Next</button>
    </nav>
</template>
