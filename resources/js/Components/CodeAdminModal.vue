<script setup>
import { ref, watch } from "vue";
import MazBtn from "maz-ui/components/MazBtn";
import { EyeIcon, EyeSlashIcon } from "@heroicons/vue/24/outline";
import BaseInput from "@/Components/BaseInput.vue";

const props = defineProps({
    show: { type: Boolean, required: true },
    message: {
        type: String,
        default: "Le nouveau PDF remplace le fichier déjà enregistré.",
    },
    loading: { type: Boolean, default: false },
    serverError: { type: String, default: "" },
});

const emit = defineEmits(["update:show", "confirm"]);

const adminCode = ref("");
const showAdminPassword = ref(false);
const adminError = ref("");

const resetFields = () => {
    adminCode.value = "";
    showAdminPassword.value = false;
    adminError.value = "";
};

watch(() => props.show, (ouvert) => {
    if (ouvert) resetFields();
});

watch(() => props.serverError, (message) => {
    adminError.value = message || "";
});

const closeModal = () => {
    emit("update:show", false);
    resetFields();
};

const confirmer = () => {
    adminError.value = "";

    if (!adminCode.value || adminCode.value.trim() === "") {
        adminError.value = "Entrez le code administrateur.";
        return;
    }

    emit("confirm", { adminCode: adminCode.value });
};
</script>

<template>
    <div v-if="show" class="fixed inset-0 bg-black/40 backdrop-blur-sm flex items-center justify-center z-[2000]">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-lg p-6">
            <h2 class="text-xl font-bold text-primary text-center mb-4">
                Confirmer le remplacement
            </h2>

            <p class="text-center text-primary-txt mb-4">
                {{ message }}
            </p>

            <BaseInput
                v-model="adminCode"
                label="Code administrateur"
                :type="showAdminPassword ? 'text' : 'password'"
                autocomplete="off"
                placeholder="Code administrateur"
                wrapper-class="mb-4 w-full"
                :error="adminError"
                @input="adminError = ''"
            >
                <template #append>
                    <button
                        type="button"
                        @click="showAdminPassword = !showAdminPassword"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-primary-txt/60 hover:text-primary"
                    >
                        <EyeIcon v-if="!showAdminPassword" class="h-5 w-5" />
                        <EyeSlashIcon v-else class="h-5 w-5" />
                    </button>
                </template>
            </BaseInput>

            <div class="flex justify-center items-center gap-3">
                <MazBtn
                    type="button"
                    size="large"
                    class="h-10 w-36 bg-gradient-to-r from-green-400 to-green-600 text-white font-semibold rounded-2xl"
                    @click="closeModal"
                    :disabled="loading"
                >
                    Annuler
                </MazBtn>

                <MazBtn
                    type="button"
                    size="large"
                    :loading="loading"
                    class="h-10 w-36 bg-gradient-to-r from-primary via-primary-dark to-primary text-white font-semibold rounded-2xl"
                    @click="confirmer"
                    :disabled="loading"
                >
                    Remplacer
                </MazBtn>
            </div>
        </div>
    </div>
</template>
