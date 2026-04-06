<script>
import AuthenticatedLayout from '@/Layouts/Authenticated.vue';
import InputError from '@/Components/InputError.vue';

export default {
    layout: AuthenticatedLayout,
};
</script>

<script setup>
import { watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SelectLocations from '@/Components/SelectLocations.vue';
import Button from '@/Components/Button.vue';


const props = defineProps({
    locations: Object,
    locRep: Object,
    success: Boolean,
});

const form = useForm({
    locationForm: props.locations.location,
});

const getDownloadLink = () => {
    const encoded = encodeURIComponent(form.locationForm);
    return `/iz/cargolist?location=${encoded}`;
};

watch(
    () => form.location,
);
</script>
form
<template>
    <Head title="IZTool" />
    <div v-if="props.success">
        Cargolist erfolgreich erstellt
    </div>
    <form @submit.prevent="form.post('/iz/cargolist')">
        <div class="my-5">
            <SelectLocations v-model="form.locationForm" v-bind:locations="locations" />
            <InputError v-if="form.errors.locationForm" v-bind:message="form.errors.locationForm" />
        </div>

        <a :href="getDownloadLink()" type="submit"
        class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 mr-2 mb-2"
        >Create Cargolist</a>
    </form>
</template>
