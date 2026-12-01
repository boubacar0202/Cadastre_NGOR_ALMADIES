<script setup>
import BoutonSupprimer from "@/Components/BoutonSupprimer.vue";
import BoutonModifier from "@/Components/BoutonModifier.vue";
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import BaseInput from '@/Components/BaseInput.vue';
import BaseSelect from '@/Components/BaseSelect.vue';
import { ref, computed, watch, onMounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { toast } from "@/Components/AppToast";
import DeleteModal from "@/Components/DeleteModal.vue";
import { debounce } from 'lodash'; 
import { Inertia } from '@inertiajs/inertia';
import axios from 'axios';
import * as XLSX from 'xlsx';

const props = defineProps({
    terrains: {
        type: Object,
        default: () => ({
            data: [],
            links: [],
            meta: { 
                current_page: 1, 
                last_page: 1, 
                total: 0,  
                per_page: 15 
            }
        })
    },
    uniqueServices: {
        type: Array,
        default: () => []
    },
    totalGeneral: {
        type: Number,
        default: 0
    },
    terrainsSansNicad: {
        type: Number,
        default: 0
    },
    filters: {
        type: Object,
        default: () => ({})
    }
});

// États
const filters = ref({
    mois: props.filters.mois || '',
    annee: props.filters.annee || '',
    numero: props.filters.numero || '',
    prenomNom: props.filters.prenomNom || '',
    NumTitre: props.filters.NumTitre || '',
    numNICAD: props.filters.numNICAD || '',
    refServiceRendu: props.filters.refServiceRendu || ''
});

const showDeleteModal = ref(false);
const selectedTerrain = ref(null);
const loadingDelete = ref(false);
const deleteCode = ref(''); 
const adminCode = ref('');
const exporting = ref(false);
const ficheOuverte = ref(null);  

// Debounced search
const debouncedSearch = debounce((page = 1) => {
    router.get(route('donnees.create'), {
        ...filters.value,
        page: page
    }, {
        preserveState: true,
        replace: true,
        preserveScroll: true
    });
}, 1500);

// Watcher sur les filtres
watch(filters, () => {
    debouncedSearch(1);
}, { deep: true });

// totalSansNicad
const totalSansNicad = computed(() => {
    return props.terrainsSansNicad || 0;
});

// Nombre total d'enregistrements
const totalEnregistrement = computed(() => {
    return props.totalGeneral || 0;
});

// Nombre total d'enregistrements de la page actuelle
const totalPageActuelle = computed(() => {
    return props.terrains.data?.length || 0;
});

// Nombre total filtré (pour l'affichage "sur X enregistrements")
const totalFiltre = computed(() => {
    return props.terrains.meta?.total || props.terrains.total || 0;
});


// Pagination simplifiée
const goToPage = (url) => {
    if (!url) return;
    
    try {
        const urlParams = new URLSearchParams(url.split('?')[1]);
        const page = urlParams.get('page');
        
        if (page) {
            router.get(route('donnees.create'), {
                ...filters.value,
                page: page
            }, {
                preserveState: true,
                replace: true,
                preserveScroll: true
            });
        }
    } catch (error) {
        console.error('Erreur de pagination:', error);
    }
};

const prevPage = () => {
    if (props.terrains.prev_page_url) {
        goToPage(props.terrains.prev_page_url);
    }
};

const nextPage = () => {
    if (props.terrains.next_page_url) {
        goToPage(props.terrains.next_page_url);
    }
};


// Ouvrir le modal de suppression
const supprimerTerrain = (terrain) => {
    if (!terrain?.id) return;
    selectedTerrain.value = terrain;
    deleteCode.value = "";
    adminCode.value = "";
    showDeleteModal.value = true;
};

// Confirmer la suppression
const confirmerSuppression = (codes) => {
    loadingDelete.value = true;
    
    router.delete(route('terrain.destroy', selectedTerrain.value.id), {
        data: {
            code: codes.adminCode
        },
        onSuccess: () => {
            showDeleteModal.value = false;
            selectedTerrain.value = null;
            toast.success('Terrain supprimé avec succès');
            debouncedSearch(props.terrains.current_page || 1);
        },
        onError: (errors) => {
            toast.error('Erreur lors de la suppression');
        },
        onFinish: () => {
            loadingDelete.value = false;
        }
    });
};

// Formatage date
const formatDate = (dateString) => {
    if (!dateString) return '';
    try {
        const date = new Date(dateString);
        if (isNaN(date.getTime())) return '';
        return date.toLocaleDateString('fr-FR', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric' });
    } catch {
        return '-';
    }
};

// Réinitialisation
const resetFilters = () => {
    filters.value = {
        mois: '',
        annee: '',
        numero: '',
        prenomNom: '',
        NumTitre: '',
        numNICAD: '',
        refServiceRendu: ''
    };
};

const texte = (...valeurs) => valeurs
    .map((valeur) => String(valeur ?? '').trim())
    .filter(Boolean)
    .join(' ');

const lienScan = (terrain) => terrain?.fichierPDF || terrain?.titulaire?.fichierPDF || '';

const rowsToExport = (rows) => rows.map((terrain, index) => ({
    'N°': index + 1,
    'N° dossier': terrain.dossier?.txt_num_dossier || '',
    'Region': terrain.region?.slt_region || '',
    'Depart.': terrain.departement?.slt_departement || '',
    'Arrond.': terrain.arrondissement?.slt_arrondissement || '',
    'Commune': terrain.commune?.slt_commune || '',
    'Service Rendue': terrain.dossier?.slt_service_rendu || '',
    'Etat Cession.': terrain.dossier?.txt_etat_cession || '',
    'Cession. définitive.': terrain.dossier?.txt_cession_definitive || '',
    'Date création': formatDate(terrain.dossier?.dt_date_creation),
    'N° Parcelle': terrain.txt_num_parcelle || '',
    'Lotissement': terrain.txt_lotissement || '',
    'Hors lotissement': terrain.txt_HorsLotissement || '',
    'N° lotissement': terrain.txt_num_lotissement || '',
    'N° Section': terrain.txt_num_section || '',
    'Appartement': terrain.txt_appartement || '',
    'N° titre': terrain.txt_num_titre || '',
    'Surface': terrain.nbr_surface || '',
    'Doc admin': terrain.slt_document_admin || '',
    'N° délib.': terrain.txt_num_deliberation || '',
    'Date délib.': formatDate(terrain.dt_date_deliberation),
    'NICAD': terrain.txt_nicad || 'NON',
    'Statut NICAD': terrain.slt_statut_nicad || '',
    'Motif Annulation NICAD': terrain.slt_motif_annulation_nicad || '',
    'Signalement/Désignation': texte(terrain.slt_signalement, terrain.slt_designationSignalement),
    'Immatric,.': terrain.references_cadastrales?.rd_immatriculation_terrain || '',
    'Dép. domaine': terrain.references_cadastrales?.slt_dependant_domaine || '',
    'Ussu born.': terrain.references_cadastrales?.ussu_bornage || '',
    'Titre mère': terrain.txt_titre_mere || '',
    'Livre Fon.': terrain.references_cadastrales?.slt_lf || '',
    'N° réquis.': terrain.references_cadastrales?.txt_num_requisition || '',
    'Surf. born.': terrain.references_cadastrales?.txt_surface_bornage || '',
    'Date born.': formatDate(terrain.references_cadastrales?.dt_date_bornage),
    'Nom géom.': terrain.references_cadastrales?.txt_nom_geometre || '',
    'Titulaire': terrain.titulaire?.slt_titulaire || '',
    'National.': terrain.titulaire?.txt_nationalite || '',
    'Civilité': terrain.titulaire?.slt_civilite || '',
    'Prénom - Nom - Dénomination': texte(terrain.titulaire?.txt_prenom, terrain.titulaire?.txt_denominationPM, terrain.titulaire?.txt_nom),
    'Pièce': terrain.titulaire?.slt_piece || '',
    'N° Pièce': terrain.titulaire?.txt_numPiece || '',
    'Date déliv.': formatDate(terrain.titulaire?.dt_date_delivrance),
    'Date naiss.': formatDate(terrain.titulaire?.dt_date_naissance),
    'Lieu naiss.': terrain.titulaire?.txt_lieu_naissance || '',
    'Adresse': terrain.titulaire?.txt_adresse || '',
    'Tél.': terrain.titulaire?.tel_telephone || '',
    'Email': terrain.titulaire?.eml_email || '',
    'Représ.': representantTitulaire(terrain.titulaire),
    'Tél Rép.': telephoneRepresentant(terrain.titulaire),
    'Date éval.': formatDate(terrain.evaluations_terrains?.dt_dateEvaluation),
}));

const exportToExcel = async () => {
    if (exporting.value || !totalFiltre.value) return;

    exporting.value = true;
    try {
        const { data } = await axios.get(route('donnees.create'), {
            params: { ...filters.value, export: 1 },
            headers: { Accept: 'application/json' },
        });
        const rows = Array.isArray(data) ? data : (data?.data || []);
        const exportData = rowsToExport(rows);

        if (!exportData.length) {
            toast.error('Aucune donnée à exporter');
            return;
        }

        const worksheet = XLSX.utils.json_to_sheet(exportData);
        const workbook = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(workbook, worksheet, 'Base de données');

        worksheet['!cols'] = Object.keys(exportData[0]).map((key) => {
            const maxLength = Math.max(
                key.length,
                ...exportData.map((row) => String(row[key] ?? '').length)
            );
            return { wch: Math.min(maxLength + 2, 40) };
        });

        const maintenant = new Date();
        const dateStr = [
            maintenant.getFullYear(),
            String(maintenant.getMonth() + 1).padStart(2, '0'),
            String(maintenant.getDate()).padStart(2, '0'),
        ].join('-');
        XLSX.writeFile(workbook, `base_donnees_${dateStr}.xlsx`);
        toast.success('Export Excel réussi');
    } catch (error) {
        console.error('Erreur export Excel:', error);
        toast.error("Erreur lors de l'export");
    } finally {
        exporting.value = false;
    }
};

// Chargement initial
onMounted(() => {
    if (!props.terrains.data?.length) {
        debouncedSearch(1);
    }
});

// ✅ Fonction pour la classe de la cellule N° Dossier
const getCellClass = (terrain) => {
    const nicad = terrain?.txt_nicad;
    const signalement = String(terrain?.slt_signalement ?? '').trim().toLowerCase();




    // Litige ou Anomalie
    if (signalement === 'litige' || signalement === 'anomalie') {
        return 'bg-red-300 text-red-800 font-bold rounded';
    }else {
            
        // NICAD vide
        if (!nicad || String(nicad).trim() === '') {
            return 'bg-blue-100 text-blue-800 font-bold rounded';
        }

        // Néant, vide ou null
        if (!signalement || signalement === 'néant' || signalement === 'neant' || signalement === 'non' || signalement === 'null') {
            return 'bg-green-100 text-green-800 font-bold rounded';
        }
 
        // NICAD explicitement absent
        if (nicad === 'NON' || nicad === 'null' || String(nicad ?? '').toLowerCase() === 'non') {
            return 'bg-blue-300 text-white font-bold rounded';
        }
 
        return 'text-primary-txt';
    }

 

    return 'text-primary-txt';
};


// ✅ Fonction pour le badge NICAD (optionnel)
const getNicadBadgeClass = (terrain) => {
    const nicad = terrain?.txt_nicad;

    if (!nicad || nicad === 'NON' || nicad === 'null' || String(nicad).toLowerCase() === 'non') {
        return 'px-2 py-0.5 bg-red-100 text-red-800 rounded-full text-xs';
    }

    if (String(nicad).length < 9) {
        return 'px-2 py-0.5 bg-yellow-100 text-yellow-800 rounded-full text-xs';
    }

    return 'px-2 py-0.5 bg-green-100 text-green-800 rounded-full text-xs';

};

function representantTitulaire(titulaire) {
    if (!titulaire) return '';
    const type = String(titulaire.slt_titulaire || '').trim().toLowerCase();
    if (type === 'personne morale') return String(titulaire.txt_perssonneRepresentantPM || '').trim();
    if (type === 'etat' || type === 'état') return String(titulaire.txt_personneResponsablePA || '').trim();
    if (type === 'personne physique') return String(titulaire.txt_representant || '').trim();
    return [titulaire.txt_representant, titulaire.txt_perssonneRepresentantPM, titulaire.txt_personneResponsablePA]
        .map((valeur) => String(valeur || '').trim())
        .filter(Boolean)
        .join(' · ');
}

function telephoneRepresentant(titulaire) {
    if (!titulaire) return '';
    const type = String(titulaire.slt_titulaire || '').trim().toLowerCase();
    if (type === 'personne morale') return String(titulaire.txt_telephonePM || '').trim();
    if (type === 'etat' || type === 'état') return String(titulaire.txt_telephonePA || '').trim();
    return String(titulaire.tel_telRepresentant || '').trim();
}

function basculerFiche(id) {
    ficheOuverte.value = ficheOuverte.value === id ? null : id;
}

function nomTitulaire(terrain) {
    return texte(terrain.titulaire?.txt_prenom, terrain.titulaire?.txt_denominationPM, terrain.titulaire?.txt_nom)
        || terrain.titulaire?.slt_titulaire
        || '';
}

function detailsTerrain(terrain) {
    return [
        ['Région', terrain.region?.slt_region],
        ['Département', terrain.departement?.slt_departement],
        ['Arrondissement', terrain.arrondissement?.slt_arrondissement],
        ['Commune', terrain.commune?.slt_commune],
        ['Service rendu', terrain.dossier?.slt_service_rendu],
        ['État cession', terrain.dossier?.txt_etat_cession],
        ['Cession définitive', terrain.dossier?.txt_cession_definitive],
        ['Date création', formatDate(terrain.dossier?.dt_date_creation)],
        ['N° parcelle', terrain.txt_num_parcelle],
        ['Lotissement', terrain.txt_lotissement],
        ['Hors lotissement', terrain.txt_HorsLotissement],
        ['N° lotissement', terrain.txt_num_lotissement],
        ['N° section', terrain.txt_num_section],
        ['Appartement', terrain.txt_appartement],
        ['Surface', terrain.nbr_surface],
        ['Doc admin', terrain.slt_document_admin],
        ['N° délibération', terrain.txt_num_deliberation],
        ['Date délibération', formatDate(terrain.dt_date_deliberation)],
        ['Statut NICAD', terrain.slt_statut_nicad],
        ['Motif annulation NICAD', terrain.slt_motif_annulation_nicad],
        ['Signalement', texte(terrain.slt_signalement, terrain.slt_designationSignalement)],
        ['Immatriculation', terrain.references_cadastrales?.rd_immatriculation_terrain],
        ['Dépendant du domaine', terrain.references_cadastrales?.slt_dependant_domaine],
        ['Ussu bornage', terrain.references_cadastrales?.ussu_bornage],
        ['Titre mère', terrain.txt_titre_mere],
        ['Livre foncier', terrain.references_cadastrales?.slt_lf],
        ['N° réquisition', terrain.references_cadastrales?.txt_num_requisition],
        ['Surface bornage', terrain.references_cadastrales?.txt_surface_bornage],
        ['Date bornage', formatDate(terrain.references_cadastrales?.dt_date_bornage)],
        ['Nom géomètre', terrain.references_cadastrales?.txt_nom_geometre],
        ['Type de titulaire', terrain.titulaire?.slt_titulaire],
        ['Nationalité', terrain.titulaire?.txt_nationalite],
        ['Civilité', terrain.titulaire?.slt_civilite],
        ['Pièce', terrain.titulaire?.slt_piece],
        ['N° pièce', terrain.titulaire?.txt_numPiece],
        ['Date délivrance', formatDate(terrain.titulaire?.dt_date_delivrance)],
        ['Date naissance', formatDate(terrain.titulaire?.dt_date_naissance)],
        ['Lieu naissance', terrain.titulaire?.txt_lieu_naissance],
        ['Adresse', terrain.titulaire?.txt_adresse],
        ['Téléphone', terrain.titulaire?.tel_telephone],
        ['Email', terrain.titulaire?.eml_email],
        ['Représentant', representantTitulaire(terrain.titulaire)],
        ['Tél. représentant', telephoneRepresentant(terrain.titulaire)],
        ['Date évaluation', formatDate(terrain.evaluations_terrains?.dt_dateEvaluation)],
    ];
}

</script>

<template>
    <Head title="Base de données">
        <link rel="icon" sizes="512x512" href="/logo-01.png">
    </Head>

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-primary-txt">
                Base de données
            </h2>
        </template>

        <div class="py-12">
            <div class="flex justify-center">
                <div class="w-full max-w-8xl">
                    <div class="bg-white shadow rounded-xl">
                        <!-- En-tête avec stats et filtres -->
                        <div class="flex flex-wrap items-center justify-between gap-4 p-4 border-b rounded-t-xl bg-primary">
                            <div class="flex flex-wrap items-center gap-4">
                                <h1 class="text-lg text-white font-semibold">
                                    Base de données
                                </h1>
                                <!-- 🔥 TOTAL GÉNÉRAL (toute la base) -->
                                <span class="text-white/80 text-sm">
                                    Total : <span class="font-bold text-white">{{ totalEnregistrement }}</span>
                                </span>
                                <span class="text-yellow-300 text-sm font-semibold">
                                    Sans NICAD : {{ totalSansNicad }}
                                </span>
                                <!-- 🔥 Affichage du nombre filtré -->
                                <span class="text-white/60 text-xs" v-if="totalPageActuelle !== totalEnregistrement">
                                    ({{ totalPageActuelle }} avec filtres)
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <BaseInput v-model="filters.mois" type="number" min="1" max="12" placeholder="Mois" wrapper-class="w-20" />
                                <BaseInput v-model="filters.annee" type="number" min="2000" max="2100" placeholder="Année" wrapper-class="w-24" />
                                <BaseInput v-model="filters.numero" type="text" placeholder="N° dossier" wrapper-class="w-32" />
                                <BaseInput v-model="filters.prenomNom" type="text" placeholder="Prénom Nom" wrapper-class="w-40" />
                                <BaseInput v-model="filters.NumTitre" type="text" placeholder="N° Titre" wrapper-class="w-40" />
                                <BaseInput v-model="filters.numNICAD" type="text" placeholder="N° NICAD" wrapper-class="w-40" />
                                <BaseSelect
                                    v-model="filters.refServiceRendu"
                                    :options="uniqueServices"
                                    placeholder="Tous les services"
                                    wrapper-class="w-44"
                                />
                                <button 
                                    @click="resetFilters"
                                    class="h-8 px-4 bg-white/20 text-white rounded-xl text-sm hover:bg-white/30 transition font-medium"
                                >
                                    ✕ Réinitialiser
                                </button>

                                <button 
                                    @click="exportToExcel"
                                    :disabled="exporting || !totalFiltre"
                                    class="h-8 px-4 bg-white/20 text-white rounded-xl text-sm hover:bg-white/30 transition font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    {{ exporting ? 'Export…' : 'Exporter Excel' }}
                                </button>
                            </div>
                        </div>

                        <!-- Delete Modal -->
                        <DeleteModal 
                            :show="showDeleteModal"
                            :itemName="selectedTerrain?.txt_num_lotissement || ''"
                            :loading="loadingDelete"
                            @update:show="showDeleteModal = $event"
                            @confirm="confirmerSuppression"
                        />

                        <!-- Tableau -->
                        <div class="p-4">
                            <div class="space-y-3 md:hidden">
                                <article
                                    v-for="terrain in terrains.data"
                                    :key="`fiche-${terrain.id}`"
                                    class="rounded-xl border border-primary-only bg-white p-3 shadow-sm"
                                >
                                    <button
                                        type="button"
                                        class="w-full text-left"
                                        :aria-expanded="ficheOuverte === terrain.id"
                                        @click="basculerFiche(terrain.id)"
                                    >
                                        <div class="flex items-start justify-between gap-3">
                                            <p class="font-mono text-sm font-bold" :class="getCellClass(terrain)">{{ terrain.dossier?.txt_num_dossier || '—' }}</p>
                                            <span :class="getNicadBadgeClass(terrain)">{{ terrain.txt_nicad || 'NON' }}</span>
                                        </div>
                                        <p class="mt-1 text-sm font-semibold text-primary-txt">{{ nomTitulaire(terrain) || '—' }}</p>
                                        <p class="mt-1 font-mono text-xs text-primary-txt">N° titre {{ terrain.txt_num_titre || '—' }}</p>
                                    </button>
                                    <div v-if="ficheOuverte === terrain.id" class="mt-3 border-t border-primary-only pt-3">
                                        <dl class="space-y-2">
                                            <div v-for="detail in detailsTerrain(terrain)" :key="detail[0]" class="grid grid-cols-[8.5rem_1fr] gap-2 text-sm">
                                                <dt class="text-primary-txt/70">{{ detail[0] }}</dt>
                                                <dd class="break-words font-medium text-primary-txt">{{ detail[1] || '—' }}</dd>
                                            </div>
                                        </dl>
                                        <div class="mt-3 flex items-center justify-between gap-3">
                                            <a
                                                v-if="lienScan(terrain)"
                                                :href="`/storage/${lienScan(terrain)}`"
                                                target="_blank"
                                                class="inline-flex items-center gap-2 text-sm font-semibold text-primary underline"
                                            >
                                                <img src="/iconePDF.png" alt="" class="h-8 w-8">
                                                PDF
                                            </a>
                                            <span v-else class="text-sm italic text-primary-txt/60">Aucun PDF</span>
                                            <div class="flex gap-2">
                                                <BoutonModifier :href="`/secretariat/edit/${terrain.id}`" />
                                                <BoutonSupprimer :disabled="loadingDelete" @click="supprimerTerrain(terrain)" />
                                            </div>
                                        </div>
                                    </div>
                                </article>
                                <p v-if="!terrains.data?.length" class="rounded-xl bg-white py-12 text-center text-base text-primary-txt">
                                    Aucun terrain trouvé
                                </p>
                            </div>
                            <div class="hidden max-h-[600px] overflow-x-auto shadow-md rounded-xl md:block">
                                <table class="table table-auto w-full text-base text-left text-primary-txt">
                                    <thead 
                                        class="sticky top-0 z-10 text-primary-txt text-font-bold text-center uppercase bg-primary-only dark:bg-gray-700 dark:text-primary-txt whitespace-nowrap bg-primary-only"
                                    >
                                        <tr class="h-10">
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N°</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° dossier</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Region</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Depart.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Arrond.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Commune</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Service Rendue</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Etat Cession.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Cession. définitive.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Date création</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° Parcelle</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Lotissement</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Hors lotissement</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° lotissement</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° Section</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Appartement</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° titre</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Surface</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Doc admin</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° délib.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Date délib.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">NICAD</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Statut NICAD</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Motif Annulation NICAD</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Signalement/Désignation</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Immatric,.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Dép. domaine</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Ussu born.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Titre mère</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Livre Fon.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° réquis.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Surf. born.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Date born.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Nom géom.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Titulaire</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">National.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Civilité</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Prénom - Nom - Dénomination</th> 
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Pièce</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">N° Pièce</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Date déliv.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Date naiss.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Lieu naiss.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Adresse</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Tél.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Email</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Représ.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Tél Rép.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">Date éval.</th>
                                            <th class="px-2 py-2 text-xs text-primary text-center font-semibold whitespace-nowrap">PDF</th>
                                            <th class="px-2 py-2 text-xs text-center bg-primary-only font-semibold whitespace-nowrap">ACTIONS</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(terrain, index) in terrains.data"
                                            :key="terrain.id"
                                            class="h-8 text-xs hover:bg-primary hover:text-primary font-semibold text-primary-txt text-center"  
                                        >
                                            <td class="sticky left-0 z-8 text-xs border bg-white px-2 py-1 whitespace-nowrap">
                                                {{ ((terrains.current_page || 1) - 1) * (terrains.per_page || 15) + index + 1 }}
                                            </td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap transition-colors duration-200" :class="(getCellClass(terrain))"><span class="font-mono">{{ terrain.dossier?.txt_num_dossier  || ''}}</span></td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.region?.slt_region || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.departement?.slt_departement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.arrondissement?.slt_arrondissement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.commune?.slt_commune || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.dossier?.slt_service_rendu || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.dossier?.txt_etat_cession || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.dossier?.txt_cession_definitive || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ formatDate(terrain.dossier?.dt_date_creation) || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_num_parcelle || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_lotissement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_HorsLotissement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_num_lotissement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_num_section || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_appartement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_num_titre || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.nbr_surface || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.slt_document_admin || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_num_deliberation || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ formatDate(terrain.dt_date_deliberation) || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap font-bold">
                                                <span :class="getNicadBadgeClass(terrain)">
                                                    {{ terrain.txt_nicad || 'NON' }}
                                                </span>
                                            </td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.slt_statut_nicad || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.slt_motif_annulation_nicad || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.slt_signalement || '' }} {{ terrain.slt_designationSignalement || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.rd_immatriculation_terrain || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.slt_dependant_domaine || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.ussu_bornage || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.txt_titre_mere || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.slt_lf || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.txt_num_requisition || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.txt_surface_bornage || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ formatDate(terrain.references_cadastrales?.dt_date_bornage) || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.references_cadastrales?.txt_nom_geometre || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.slt_titulaire || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.txt_nationalite || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.slt_civilite || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.txt_prenom || '' }} {{ terrain.titulaire?.txt_denominationPM || '' }} {{ terrain.titulaire?.txt_nom || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.slt_piece || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.txt_numPiece || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ formatDate(terrain.titulaire?.dt_date_delivrance) || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ formatDate(terrain.titulaire?.dt_date_naissance) || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.txt_lieu_naissance || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.txt_adresse || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.tel_telephone || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ terrain.titulaire?.eml_email || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ representantTitulaire(terrain.titulaire) }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ telephoneRepresentant(terrain.titulaire) }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">{{ formatDate(terrain.evaluations_terrains?.dt_dateEvaluation) || '' }}</td>
                                            <td class="px-2 py-1 text-xs border whitespace-nowrap">
                                                <a
                                                    v-if="lienScan(terrain)"
                                                    :href="`/storage/${lienScan(terrain)}?t=${Date.now()}`"
                                                    target="_blank"
                                                    class="text-blue-500 underline flex justify-center items-center"
                                                > 
                                                    <img src="/iconePDF.png" alt="PDF" class="w-8 h-8 mx-auto">
                                                </a>
                                                <span v-else class="text-primary-txt/60 italic">Aucun PDF</span>
                                            </td>
                                            <td class="sticky right-0 z-8 px-2 py-1 border bg-white whitespace-nowrap">
                                                <div class="flex justify-center gap-2">
                                                    <!-- Edit -->  
                                                    <BoutonModifier :href="`/secretariat/edit/${terrain.id}`" /> 

                                                    <!-- Delete -->
                                                    <BoutonSupprimer :disabled="loadingDelete" @click="supprimerTerrain(terrain)" />
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Message si aucun résultat -->
                                        <tr v-if="!terrains.data?.length">
                                            <td colspan="49" class="text-center py-12 text-primary-txt text-base">
                                                Aucun terrain trouvé
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Pagination -->
                        <div class="p-4 border-t flex flex-wrap justify-between items-center gap-4 bg-gray-50 rounded-b-xl">  
                            <!-- Pagination -->
                            <div class="flex gap-1 flex-wrap">
                                <button 
                                    @click="prevPage"
                                    :disabled="!terrains.prev_page_url"
                                    class="px-3 py-1.5 rounded-lg text-sm font-medium transition disabled:opacity-40 disabled:cursor-not-allowed bg-gray-200 hover:bg-gray-300 text-primary-txt"
                                >
                                    ← Précédent
                                </button>
                                
                                <button 
                                    v-for="link in terrains.links" 
                                    :key="link.label"
                                    @click="goToPage(link.url)"
                                    :disabled="!link.url"
                                    :class="[
                                        'px-3.5 py-1.5 rounded-lg text-sm font-medium transition',
                                        link.active 
                                            ? 'bg-primary text-white shadow-md' 
                                            : 'bg-gray-200 hover:bg-gray-300 text-primary-txt',
                                        !link.url ? 'opacity-40 cursor-not-allowed' : ''
                                    ]"
                                    v-html="link.label"
                                >
                                </button>
                                
                                <button 
                                    @click="nextPage"
                                    :disabled="!terrains.next_page_url"
                                    class="px-3 py-1.5 rounded-lg text-sm font-medium transition disabled:opacity-40 disabled:cursor-not-allowed bg-gray-200 hover:bg-gray-300 text-primary-txt"
                                >
                                    Suivant →
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
/* Toutes les cellules sur une seule ligne */
table tr td,
table tr th {
white-space: nowrap !important;
padding: 4px 8px !important;
font-size: 0.75rem !important;
}

thead th {
white-space: nowrap !important;
padding: 6px 8px !important;
font-size: 0.70rem !important;
}

/* Survol des lignes */
tr:hover td {
background-color: #f8fafc;
}

/* Animation des boutons */
button:active:not(:disabled) {
transform: scale(0.95);
}

/* Couleurs pour la cellule N° Dossier */
.bg-blue-100 {
background-color: #dbeafe !important;
}
.bg-blue-200 {
background-color: #bfdbfe !important;
}
.bg-blue-300 {
background-color: #93c5fd !important;
}
.text-blue-800 {
color: #1e40af !important;
}
.text-white {
color: #ffffff !important;
}
.rounded {
border-radius: 0.25rem;
}

/* Badges */
.bg-red-100 {
background-color: #fee2e2 !important;
}
.bg-red-300 {
background-color: #fca5a5 !important;
}
.text-red-800 {
color: #991b1b !important;
}
.bg-yellow-100 {
background-color: #fef9c3 !important;
}
.text-yellow-800 {
color: #854d0e !important;
}
.bg-green-100 {
background-color: #dcfce7 !important;
}
.text-green-800 {
color: #166534 !important;
}
.rounded-full {
border-radius: 9999px !important;
}
</style>