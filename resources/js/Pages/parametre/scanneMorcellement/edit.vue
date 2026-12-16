<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, useForm } from "@inertiajs/vue3";
import MazBtn from "maz-ui/components/MazBtn";
import CodeAdminModal from "@/Components/CodeAdminModal.vue";
import { computed, ref } from "vue";
import BaseInput from "@/Components/BaseInput.vue";
import BaseSelect from "@/Components/BaseSelect.vue";
import { toast } from "@/Components/AppToast";
import DefaultLayout from "@/Layouts/DefaultLayout.vue";
import { Link } from "@inertiajs/vue3";

defineOptions({ layout: DefaultLayout });

const TAILLE_MAX = 40 * 1024 * 1024;

const props = defineProps({
    dossier: { type: Object, required: true },
    natures: { type: Array, default: () => [] },
    recherche: { type: String, default: "" },
});

const showCodeModal = ref(false);
const codeErreur = ref("");

const retour = computed(() => route("parametre.scanneMorcellement.create", props.recherche ? { q: props.recherche } : {}));

const form = useForm({
    _method: "put",
    numero_tf: props.dossier.numero_tf ?? "",
    nature: props.dossier.nature ?? "",
    fichier_pdf: null,
    code: "",
    recherche: props.recherche || "",
});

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
    form.post(route("parametre.scanneMorcellement.update", props.dossier.id), {
        forceFormData: true,
        preserveScroll: true,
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
</script>

<template>
    <Head title="Modifier un scanne morcellement" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-primary-txt">
                Modifier un dossier scanné
            </h2>
        </template>

        <div class="py-12">
            <div class="flex justify-center">
                <div class="w-full max-w-8xl px-2 py-2">
                    <div class="bg-white shadow-md rounded-xl">
                        <div class="p-4 border-b bg-primary rounded-t-xl flex items-center justify-between gap-3">
                            <h1 class="text-lg text-white font-semibold">
                                {{ dossier.numero_tf }} — {{ dossier.nature_libelle }}
                            </h1>
                            <Link :href="retour" class="text-sm font-semibold text-white underline">
                                Retour à la liste
                            </Link>
                        </div>

                        <form @submit.prevent="envoyer()" enctype="multipart/form-data">
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-2">
                                    <BaseInput
                                        id="numero_tf"
                                        v-model="form.numero_tf"
                                        label="Numéro de TF"
                                        type="text"
                                        wrapper-class="sm:col-span-2"
                                        required
                                        :custom-error="form.errors.numero_tf"
                                    />

                                    <BaseSelect
                                        id="nature"
                                        v-model="form.nature"
                                        label="Nature du PDF"
                                        :options="natures"
                                        wrapper-class="sm:col-span-2"
                                        required
                                        :custom-error="form.errors.nature"
                                    />

                                    <BaseInput
                                        type="file"
                                        accept="application/pdf"
                                        label="Nouveau PDF"
                                        name="fichier_pdf"
                                        wrapper-class="sm:col-span-2"
                                        :custom-error="form.errors.fichier_pdf"
                                        @change="handleFileUpload"
                                    />
                                </div>

                                <p v-if="dossier.fichier_pdf" class="mt-4 text-sm text-primary-txt">
                                    PDF actuel :
                                    <a
                                        :href="`/storage/${dossier.fichier_pdf}`"
                                        target="_blank"
                                        rel="noopener"
                                        class="font-semibold text-primary underline"
                                    >
                                        Ouvrir le PDF
                                    </a>
                                </p>

                                <div class="flex justify-center mt-4">
                                    <MazBtn
                                        type="submit"
                                        :loading="form.processing"
                                        no-shadow
                                        no-hover-effect
                                        class="w-64 h-10 text-white bg-gradient-to-r from-primary via-primary-dark to-primary font-medium rounded-lg text-sm px-5 py-2.5 text-center"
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

        <CodeAdminModal
            :show="showCodeModal"
            :loading="form.processing"
            :server-error="codeErreur"
            message="Le nouveau PDF remplace le fichier actuel de ce dossier."
            @update:show="showCodeModal = $event"
            @confirm="confirmerRemplacement"
        />
    </AuthenticatedLayout>
</template>
