<script setup>
import BoutonSupprimer from "@/Components/BoutonSupprimer.vue";
import BoutonModifier from "@/Components/BoutonModifier.vue";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"; 
import { Head, useForm, usePage } from '@inertiajs/vue3'; 
import MazBtn from "maz-ui/components/MazBtn"; 
import { computed, ref, watch } from "vue";
import axios from "axios";
import { toast } from "@/Components/AppToast";  
import DefaultLayout from "@/Layouts/DefaultLayout.vue";
import { Inertia } from '@inertiajs/inertia';
import BaseInput from "@/Components/BaseInput.vue";
import BaseSelect from "@/Components/BaseSelect.vue";
import DeleteModal from "@/Components/DeleteModal.vue";
 
defineOptions({ layout: DefaultLayout });

const isAdmin = computed(() => usePage().props.auth?.user?.role === "admin");

const loadingDelete = ref(false);
const showModal = ref(false); 
const showPassword = ref(false)
const showPasswordConfirmation = ref(false)
const showDeleteUtilisateur = ref(false)
const selectedUtilisateur = ref(null)

const togglePassword = () => {
  showPassword.value = !showPassword.value
}

const togglePasswordConfirmation = () => {
  showPasswordConfirmation.value = !showPasswordConfirmation.value
}
  
const form = useForm({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
    role: "",
    fonction: "",
});

const roleOptions = [
    { label: "Administrateur", value: "admin" },
    { label: "Utilisateur", value: "user" },
];

const fonctions = [
    { label: "Chef de Bureau", value: "Chef de Bureau" },
    { label: "Secrétaire", value: "Secrétaire" },
    { label: "Géomètre", value: "Géomètre" },
    { label: "Géomaticien", value: "Géomaticien" },
    { label: "Agent Administratif", value: "Agent Administratif" },
    { label: "Agent", value: "Agent" },
    { label: "Particulier", value: "Particulier" },
    { label: "Benevole", value: "Benevole" },
    { label: "Stagiaire", value: "Stagiaire" },
];

const fonctionOptions = computed(() => (
    form.role === "admin"
        ? fonctions
        : fonctions.filter((option) => option.value !== "Chef de Bureau")
));

watch(() => form.role, (role) => {
    if (role !== "admin" && form.fonction === "Chef de Bureau") {
        form.fonction = "";
    }
});

const ouvrirModal = () => {
    form.reset();
    form.clearErrors();
    showPassword.value = false;
    showPasswordConfirmation.value = false;
    showModal.value = true;
};

const fermerModal = () => {
    showModal.value = false;
    showPassword.value = false;
    showPasswordConfirmation.value = false;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    form.post(route("parametre.admin.store"), {
        preserveScroll: true,
        onSuccess: (page) => {
            toast.success(page.props.flash?.success || "Utilisateur créé avec succès.");
            fermerModal();
        },
        onError: () => {
            toast.error("Veuillez corriger les champs du formulaire.");
        } });
}; 

const props = defineProps({
    users: {
        type: Array,
        default: () => []
    }
});
  
// Ouvrir le modal de suppression
const supprimerUtilisateur = (user) => {
    if (!user?.id) return;
    selectedUtilisateur.value = user;
    showDeleteUtilisateur.value = true;
};

// Confirmer la suppression
const confirmerSuppressionUtilisateur = async ({ adminCode } = {}) => {
    if (!selectedUtilisateur.value?.id || loadingDelete.value) return;

    if (!adminCode || String(adminCode).trim() === "") {
        toast.error("Veuillez entrer le code administrateur.");
        return;
    }

    try {
        loadingDelete.value = true; 
        const url = route('parametre.admin.destroy', selectedUtilisateur.value.id);
        const { data } = await axios.delete(url, {
            data: { code: String(adminCode).trim() }
        });

        if (data.success) {
            showDeleteUtilisateur.value = false;
            toast.success(data.message);
            Inertia.reload({ preserveState: false });
        } else {
            toast.error(data.message);
        }

    } catch (error) {
        console.error("Erreur suppression :", error);
        toast.error(error.response?.data?.message || "Impossible de supprimer l'utilisateur !");
    } finally {
        loadingDelete.value = false;
    }
};
 

</script>

<template>
    <Head title="Utilisateurs" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-primary-txt">Liste des Utilisateurs</h2>
        </template>

        <div class="py-12">
            <div class="flex justify-center">
                <div class="w-full max-w-8xl">
                    <div class="bg-white shadow-md rounded-xl">

                        <!-- Delete Modal -->
                        <DeleteModal 
                            :show="showDeleteUtilisateur"
                            :itemName="selectedUtilisateur?.name || ''"
                            :loading="loadingDelete"
                            @update:show="showDeleteUtilisateur = $event"
                            @confirm="confirmerSuppressionUtilisateur"
                        />

                        <!-- End Delete Modal -->
                        <div class="p-4 border-b bg-primary flex items-center justify-between rounded-t-xl gap-2"> 
                            <h2 class="text-xl font-semibold leading-tight text-white">Liste des Utilisateurs</h2>
                           
                            <div class="flex items-center justify-end">
                                <button
                                    type="button"
                                    @click="ouvrirModal"
                                    class="inline-flex items-center gap-2 bg-primary-only text-primary-txt font-semibold leading-tight 
                                    px-4 py-2 rounded-lg shadow-md transition duration-200 hover:brightness-110 hover:-translate-y-0.5 hover:shadow-lg 
                                    hover:bg-primary-only hover:font-bold focus:outline-none focus:ring-2 focus:ring-white/70 active:translate-y-0"
                                >
                                    <i class="fas fa-plus">Ajouter un Utilisateur</i> 
                                </button>
                            </div>
                        </div>

                        <Transition
                            enter-active-class="transition ease-out duration-200"
                            enter-from-class="opacity-0"
                            enter-to-class="opacity-100"
                            leave-active-class="transition ease-in duration-150"
                            leave-from-class="opacity-100"
                            leave-to-class="opacity-0">
                            <div v-if="showModal"
                                class="fixed inset-0 z-[2000] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
                                @click.self="fermerModal">
                                <div class="bg-white rounded-xl shadow-md w-full max-w-2xl">
                                    <div class="p-4 border-b bg-primary flex items-center justify-between rounded-t-xl">
                                        <h3 class="text-xl font-semibold leading-tight text-white">Ajouter un Utilisateur</h3>
                                        <button 
                                            type="button" 
                                            class="text-white text-4xl hover:text-red-500 hover:cursor-pointer hover:font-bold transition-colors duration-200 leading-none px-2" 
                                            @click="fermerModal" aria-label="Fermer"
                                        >
                                            ×
                                        </button>
                                    </div>

                                    <form @submit.prevent="submitForm">
                                        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <BaseInput
                                                class="md:col-span-2"
                                                label="Nom complet"
                                                name="name"
                                                required
                                                v-model="form.name"
                                                :error="form.errors.name"
                                            />

                                            <BaseInput
                                                label="Adresse email"
                                                name="email"
                                                type="email"
                                                required
                                                v-model="form.email"
                                                :error="form.errors.email"
                                            />

                                            <BaseInput
                                                label="Mot de passe"
                                                name="password"
                                                :type="showPassword ? 'text' : 'password'"
                                                required
                                                autocomplete="new-password"
                                                v-model="form.password"
                                                :error="form.errors.password"
                                            >
                                                <template #append>
                                                    <button
                                                        type="button"
                                                        @click="togglePassword"
                                                        class="absolute right-3 top-1/2 -translate-y-1/2 text-primary-txt"
                                                    >
                                                        <span v-if="showPassword">👁️</span>
                                                        <span v-else>👁️‍🗨️</span>
                                                    </button>
                                                </template>
                                            </BaseInput>

                                            <BaseInput
                                                label="Confirmation du mot de passe"
                                                name="password_confirmation"
                                                :type="showPasswordConfirmation ? 'text' : 'password'"
                                                required
                                                autocomplete="new-password"
                                                v-model="form.password_confirmation"
                                                :error="form.errors.password_confirmation"
                                            >
                                                <template #append>
                                                    <button
                                                        type="button"
                                                        @click="togglePasswordConfirmation"
                                                        class="absolute right-3 top-1/2 -translate-y-1/2 text-primary-txt"
                                                    >
                                                        <span v-if="showPasswordConfirmation">👁️</span>
                                                        <span v-else>👁️‍🗨️</span>
                                                    </button>
                                                </template>
                                            </BaseInput> 

                                            <BaseSelect
                                                label="Rôle"
                                                name="role"
                                                required
                                                placeholder="Choisir un rôle"
                                                :options="roleOptions"
                                                v-model="form.role"
                                                :custom-error="form.errors.role"
                                            />

                                            <BaseSelect
                                                label="Fonction"
                                                name="fonction"
                                                required
                                                placeholder="Choisir une fonction"
                                                :options="fonctionOptions"
                                                v-model="form.fonction"
                                                :custom-error="form.errors.fonction"
                                            />
                                        </div>
                                        <br>

                                        <div class="flex justify-center gap-3 pb-6">
                                            <button 
                                                type="button" 
                                                @click="fermerModal" 
                                                class="px-3 py-1.5 rounded-lg border border-gray-300 text-primary-txt font-medium hover:cursor-pointer hover:bg-red-400 hover:text-white hover:font-bold transition-colors duration-200"
                                            >
                                                Annuler
                                            </button>
                                            <MazBtn
                                                no-shadow
                                                no-hover-effect
                                                type="submit"
                                                :disabled="form.processing"
                                                class="h-10 text-white bg-gradient-to-r from-primary via-primary-dark to-primary
                                                    hover:bg-gradient-to-br hover:cursor-pointer hover:font-bold focus:ring-4 focus:outline-none focus:ring-blue-300
                                                    font-medium rounded-lg text-xs px-5 py-2 text-center"
                                                size="medium"
                                            >
                                                Enregistrer
                                            </MazBtn>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </Transition> 

                        <!-- Tableau des Utilisateurs -->
                        <div class="p-6">  
                            <div class="max-h-[600px] overflow-x-auto shadow-md rounded-xl mt-4">
                                <div class="container">
                                    <div class="card-body">
                                        <table class="table table-auto w-full text-base text-left text-primary-txt">
                                            <thead
                                                class="sticky top-0 z-10 text-primary-txt text-center uppercase bg-primary-form bg-gray-50 dark:bg-gray-700 dark:text-primary-txt whitespace-nowrap"
                                            >
                                                <tr class="h-10  text-sm text-white text-center font-semibold">
                                                    <th class="px-2 py-2 border text-white bg-primary font-bold">N°</th>
                                                    <th class="px-2 py-2 border text-white bg-primary font-bold">Prénom & Nom</th>
                                                    <th class="px-2 py-2 border text-white bg-primary font-bold">Email</th> 
                                                    <th class="px-2 py-2 border text-white bg-primary font-bold">Rôle</th>
                                                    <th class="px-2 py-2 border text-white bg-primary font-bold">Fonction</th>
                                                    <th class="px-2 py-2 border text-white bg-primary font-bold">Habilitations</th>
                                                    <th class="px-2 py-2 border text-white bg-primary-only font-bold">ACTIONS</th>
                                                </tr>
                                            </thead>

                                            <tbody>
                                                <tr
                                                    v-for="(user, index) in props.users" 
                                                    :key="user?.id ?? index"
                                                    class="h-8 bg-white text-sm text-primary-txt text-center hover:bg-primary-form"
                                                >
                                                    <td class="sticky left-0 z-0 border bg-white px-6 py-4">{{ index + 1 }}</td> 
                                                    <td class="px-2 py-1 border whitespace-nowrap">{{ user.name || '-' }}</td>
                                                    <td class="px-2 py-1 border whitespace-nowrap">{{ user.email  || '-' }}</td>  
                                                    <td class="px-2 py-1 border whitespace-nowrap bg-primary-only">{{ user.role || '-' }}</td>
                                                    <td class="px-2 py-1 border whitespace-nowrap">{{ user.fonction || '-' }}</td>
                                                    <td class="px-2 py-1 border text-left">{{ (user.habilitations || []).join(', ') || 'Aucune' }}</td>
                                                    <td class="px-2 py-1 border flex justify-center gap-2">
                                                        <!-- Edit -->  
                                                        <BoutonModifier :href="`/parametre/adminEdit/${user.id}`" />
                            
                                                        <!-- Delete -->
                                                        <BoutonSupprimer v-if="isAdmin" :disabled="loadingDelete" @click="() => supprimerUtilisateur(user)" />
                                                    </td>
                                                </tr>

                                                <!-- si aucun Utilisateur -->
                                                <tr v-if="!props.users || props.users.length === 0"> 
                                                    <td class="px-6 py-4 text-center text-primary-txt/60 italic" colspan="9">Aucun Utilisateur trouvé.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

