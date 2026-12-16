<script setup>
import BoutonSupprimer from "@/Components/BoutonSupprimer.vue";
import BoutonModifier from "@/Components/BoutonModifier.vue";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import MazBtn from "maz-ui/components/MazBtn";
import DeleteModal from "@/Components/DeleteModal.vue";
import CodeAdminModal from "@/Components/CodeAdminModal.vue";
import { computed, onUnmounted, ref, watch } from "vue";
import BaseInput from "@/Components/BaseInput.vue";
import BaseSelect from "@/Components/BaseSelect.vue";
import { toast } from "@/Components/AppToast";
import DefaultLayout from "@/Layouts/DefaultLayout.vue";
import axios from "axios";

defineOptions({ layout: DefaultLayout });

const TAILLE_MAX = 40 * 1024 * 1024;

const props = defineProps({
    dossiers: { type: Object, required: true },
    natures: { type: Array, default: () => [] },
    filtre: { type: String, default: "" },
});

const fileInputKey = ref(0);
const showDeleteModal = ref(false);
const showCodeModal = ref(false);
const loadingDelete = ref(false);
const codeErreur = ref("");
const dossierSupprime = ref(null);
const recherche = ref(props.filtre || "");
let rechercheTimer;

const form = useForm({
    numero_tf: "",
    nature: "",
    fichier_pdf: null,
    code: "",
});

watch(() => props.filtre, (valeur) => {
    if ((valeur || "") !== recherche.value) {
        recherche.value = valeur || "";
    }
});

watch(recherche, (valeur) => {
    clearTimeout(rechercheTimer);
    rechercheTimer = setTimeout(() => {
        if ((valeur || "") === (props.filtre || "")) return;
        router.get(
            route("parametre.scanneMorcellement.create"),
            valeur ? { q: valeur } : {},
            { preserveState: true, preserveScroll: true, replace: true }
        );
    }, 300);
});

onUnmounted(() => clearTimeout(rechercheTimer));

const pages = computed(() => (props.dossiers.links || []).slice(1, -1));
const total = computed(() => props.dossiers.total || 0);

function messageErreur(valeur) {
    if (Array.isArray(valeur)) return valeur[0] || "";
    return valeur || "";
}

function afficherErreurs(errors, ignorer = []) {
    Object.entries(errors || {}).forEach(([cle, valeur]) => {
        if (ignorer.includes(cle)) return;
        const texte = messageErreur(valeur);
        if (texte) toast.error(texte);
    });
}

function handleFileUpload(event) {
    const file = event.target.files?.[0];
    if (!file) {
        form.fichier_pdf = null;
        return;
    }

    if (file.type !== "application/pdf") {
        toast.error("Le fichier doit être au format PDF.");
        event.target.value = "";
        form.fichier_pdf = null;
        return;
    }

    if (file.size > TAILLE_MAX) {
        toast.error("La taille du fichier ne doit pas dépasser 40 Mo.");
        event.target.value = "";
        form.fichier_pdf = null;
        return;
    }

    form.fichier_pdf = file;
}

function envoyer(code = "") {
    form.code = code;
    form.numero_tf = form.numero_tf.trim();
    form.post(route("parametre.scanneMorcellement.store"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (page) => {
            showCodeModal.value = false;
            codeErreur.value = "";
            const message = page.props.flash?.success;
            if (message) toast.success(message);
            form.reset();
            form.nature = "";
            fileInputKey.value++;
        },
        onError: (errors) => {
            if (errors.code) {
                codeErreur.value = messageErreur(errors.code);
                showCodeModal.value = true;
            } else if (errors.remplacement) {
                codeErreur.value = "";
                showCodeModal.value = true;
            } else {
                showCodeModal.value = false;
            }
            afficherErreurs(errors, ["remplacement", "code"]);
        },
    });
}

function confirmerRemplacement({ adminCode } = {}) {
    envoyer(String(adminCode || "").trim());
}

function lienModification(dossier) {
    return route("parametre.scanneMorcellement.edit", {
        scanneMorcellement: dossier.id,
        ...(props.filtre ? { q: props.filtre } : {}),
    });
}

function allerA(url) {
    if (!url) return;
    router.visit(url, { preserveState: true, preserveScroll: true });
}

function demanderSuppression(dossier) {
    dossierSupprime.value = dossier;
    showDeleteModal.value = true;
}

async function confirmerSuppression({ adminCode } = {}) {
    if (!dossierSupprime.value || loadingDelete.value) return;

    if (!adminCode || String(adminCode).trim() === "") {
        toast.error("Veuillez entrer le code administrateur.");
        return;
    }

    try {
        loadingDelete.value = true;
        const url = route("parametre.scanneMorcellement.destroy", dossierSupprime.value.id);
        const { data } = await axios.delete(url, { data: { code: String(adminCode).trim() } });

        if (data.success) {
            toast.success(data.message);
            showDeleteModal.value = false;
            router.reload({ preserveScroll: true });
        } else {
            toast.error(data.message || "Code invalide.");
        }
    } catch (error) {
        if (error.response?.status === 403) {
            toast.error(error.response.data.message || "Code invalide, veuillez contacter l'administrateur.");
        } else if (error.response?.status === 429) {
            toast.error(error.response.data?.message || "Trop de tentatives. Réessayez dans une minute.");
        } else {
            toast.error("Impossible de supprimer l'enregistrement.");
        }
    } finally {
        loadingDelete.value = false;
    }
}
</script>

<template>
    <Head title="Scanne Morcellement" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-primary-txt">
                Scanne Morcellement
            </h2>
        </template>

        <div class="py-12">
            <div class="flex justify-center">
                <div class="w-full max-w-8xl px-2 py-2">
                    <div class="bg-white shadow-md rounded-xl">
                        <div class="p-4 border-b bg-primary rounded-t-xl">
                            <h1 class="text-lg text-white font-semibold">
                                Enregistrer un dossier scanné
                            </h1>
                        </div>

                        <form @submit.prevent="envoyer()" enctype="multipart/form-data">
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-2">
                                    <BaseInput
                                        id="numero_tf"
                                        v-model="form.numero_tf"
                                        label="Numéro de TF"
                                        type="text"
                                        class="sm:col-span-2"
                                        wrapper-class="sm:col-span-2"
                                        required
                                        :custom-error="form.errors.numero_tf"
                                    />

                                    <BaseSelect
                                        id="nature"
                                        v-model="form.nature"
                                        label="Nature du PDF"
                                        placeholder="Sélectionner"
                                        :options="natures"
                                        wrapper-class="sm:col-span-2"
                                        required
                                        :custom-error="form.errors.nature"
                                    />

                                    <BaseInput
                                        :key="fileInputKey"
                                        type="file"
                                        accept="application/pdf"
                                        label="PDF"
                                        name="fichier_pdf"
                                        wrapper-class="sm:col-span-2"
                                        required
                                        :custom-error="form.errors.fichier_pdf"
                                        @change="handleFileUpload"
                                    />
                                </div>

                                <div class="flex justify-center">
                                    <MazBtn
                                        type="submit"
                                        :loading="form.processing"
                                        no-shadow
                                        no-hover-effect
                                        class="w-64 h-10 text-white bg-gradient-to-r from-primary via-primary-dark
                                               to-primary font-medium rounded-lg text-sm px-5 py-2.5 text-center mt-2"
                                        size="medium"
                                    >
                                        Enregistrer
                                    </MazBtn>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="pb-12">
            <div class="flex justify-center">
                <div class="w-full max-w-8xl px-2">
                    <div class="bg-white shadow-md rounded-xl">
                        <div class="p-4 border-b bg-primary rounded-t-xl">
                            <h1 class="text-lg text-white font-semibold">Dossiers scannés</h1>
                        </div>
                        <div class="p-6">
                            <div class="p-4 bg-primary-form border border-primary-only rounded-xl">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <h2 class="text-lg text-primary-txt font-bold">
                                        Nombre de dossiers
                                        <span v-if="total > 0">({{ total }})</span>
                                        <span v-else class="text-red-600">Aucun dossier</span>
                                    </h2>
                                    <BaseInput
                                        v-model="recherche"
                                        type="search"
                                        label="Recherche"
                                        placeholder="Numéro de TF"
                                        wrapper-class="w-64"
                                    />
                                </div>
                            </div>

                            <div class="max-h-[600px] overflow-auto rounded-xl border border-primary-only mt-4">
                                <table class="table-auto w-full text-sm text-left text-primary-txt">
                                    <thead class="sticky top-0 z-10 text-center whitespace-nowrap">
                                        <tr class="h-10">
                                            <th class="px-3 py-2 text-xs text-primary font-bold text-center border bg-primary-only">N°</th>
                                            <th class="px-3 py-2 text-xs text-primary font-bold text-center border bg-primary-only">Numéro de TF</th>
                                            <th class="px-3 py-2 text-xs text-primary font-bold text-center border bg-primary-only">Nature</th>
                                            <th class="px-3 py-2 text-xs text-primary font-bold text-center border bg-primary-only">Date</th>
                                            <th class="px-3 py-2 text-xs text-primary font-bold text-center border bg-primary-only">Administrateur</th>
                                            <th class="px-3 py-2 text-xs text-primary font-bold text-center border bg-primary-only">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(dossier, index) in dossiers.data"
                                            :key="dossier.id"
                                            class="h-10 bg-white text-center text-sm whitespace-nowrap hover:bg-primary-only"
                                        >
                                            <td class="px-4 py-2 border border-primary-only font-bold">
                                                {{ (dossiers.from || 1) + index }}
                                            </td>
                                            <td class="px-2 py-2 border border-primary-only">{{ dossier.numero_tf }}</td>
                                            <td class="px-2 py-2 border border-primary-only">{{ dossier.nature_libelle }}</td>
                                            <td class="px-2 py-2 border border-primary-only">{{ dossier.date_libelle }}</td>
                                            <td class="px-2 py-2 border border-primary-only">{{ dossier.administrateur }}</td>
                                            <td class="px-4 py-2 border border-primary-only">
                                                <div class="flex items-center justify-center gap-2">
                                                    <a
                                                        :href="`/storage/${dossier.fichier_pdf}`"
                                                        target="_blank"
                                                        rel="noopener"
                                                        class="inline-flex items-center justify-center whitespace-nowrap rounded-md border border-primary bg-white px-2.5 py-1 text-xs font-semibold text-primary hover:bg-primary hover:text-white"
                                                    >
                                                        Ouvrir
                                                    </a>
                                                    <BoutonModifier :href="lienModification(dossier)" />
                                                    <BoutonSupprimer @click="demanderSuppression(dossier)" />
                                                </div>
                                            </td>
                                        </tr>
                                        <tr v-if="!dossiers.data?.length">
                                            <td colspan="6" class="py-10 text-center text-primary-txt">
                                                {{ filtre ? "Aucun dossier pour ce numéro." : "Aucun dossier enregistré." }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div v-if="dossiers.last_page > 1" class="mt-4 flex flex-wrap items-center justify-center gap-1">
                                <button
                                    type="button"
                                    class="px-3 py-1.5 rounded-lg text-sm font-medium bg-gray-200 text-primary-txt disabled:opacity-40"
                                    :disabled="!dossiers.prev_page_url"
                                    @click="allerA(dossiers.prev_page_url)"
                                >
                                    Précédent
                                </button>
                                <button
                                    v-for="link in pages"
                                    :key="link.label"
                                    type="button"
                                    class="px-3.5 py-1.5 rounded-lg text-sm font-medium"
                                    :class="link.active ? 'bg-primary text-white' : 'bg-gray-200 text-primary-txt'"
                                    :disabled="!link.url"
                                    @click="allerA(link.url)"
                                    v-html="link.label"
                                />
                                <button
                                    type="button"
                                    class="px-3 py-1.5 rounded-lg text-sm font-medium bg-gray-200 text-primary-txt disabled:opacity-40"
                                    :disabled="!dossiers.next_page_url"
                                    @click="allerA(dossiers.next_page_url)"
                                >
                                    Suivant
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <DeleteModal
            :show="showDeleteModal"
            :itemName="dossierSupprime ? `${dossierSupprime.numero_tf} — ${dossierSupprime.nature_libelle}` : ''"
            :loading="loadingDelete"
            @update:show="showDeleteModal = $event"
            @confirm="confirmerSuppression"
        />

        <CodeAdminModal
            :show="showCodeModal"
            :loading="form.processing"
            :server-error="codeErreur"
            message="Un PDF existe déjà pour ce numéro et cette nature. Le nouveau fichier remplace l'ancien."
            @update:show="showCodeModal = $event"
            @confirm="confirmerRemplacement"
        />
    </AuthenticatedLayout>
</template>
