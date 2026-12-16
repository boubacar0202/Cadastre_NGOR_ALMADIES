<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
    laravelVersion: {
        type: String,
        required: true,
    },
    phpVersion: {
        type: String,
        required: true,
    },
});

const services = [
    {
        title: 'Dossiers',
        text: 'Enregistrement et suivi des dossiers cadastraux du centre.',
    },
    {
        title: 'Courriers',
        text: 'Arrivées, départs et courriers encore en instance.',
    },
    {
        title: 'Matrice',
        text: 'Parcelles, NICAD, lotissements et mutations.',
    },
    {
        title: 'Plans',
        text: 'Consultation cartographique et points densifiés.',
    },
];
</script>

<template>
    <Head title="Cadastre de Ngor Almadies">
        <link rel="icon" sizes="512x512" href="/logo-01.png">
    </Head>

    <div class="flex h-dvh min-h-0 flex-col overflow-hidden bg-primary-layout text-primary-txt">
        <div class="h-1 shrink-0 bg-gradient-to-r from-primary via-primary-menu to-primary-only"></div>

        <header class="z-20 shrink-0 border-b border-primary-only/80 bg-white/90 backdrop-blur-md">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-2 sm:px-6">
                <img
                    src="/logo.jpg"
                    alt="Direction Générale des Impôts et des Domaines"
                    class="h-10 w-auto sm:h-12"
                >

                <nav v-if="canLogin" class="flex shrink-0 items-center gap-2">
                    <Link
                        v-if="$page.props.auth.user"
                        :href="route('dashboard')"
                        class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-md transition hover:bg-primary-dark"
                    >
                        Tableau de bord
                    </Link>
                    <template v-else>
                        <Link
                            v-if="canRegister"
                            :href="route('register')"
                            class="hidden rounded-xl border border-primary-only px-4 py-2.5 text-sm text-primary-txt transition hover:bg-primary-form sm:inline-flex"
                        >
                            S'inscrire
                        </Link>
                        <Link
                            :href="route('login')"
                            class="rounded-xl border border-primary-only bg-primary px-4 py-2.5 text-sm text-white shadow-md transition hover:bg-primary-dark"
                        >
                            Se connecter
                        </Link>
                    </template>
                </nav>
            </div>
        </header>

        <main class="mx-auto flex min-h-0 w-full max-w-6xl flex-1 flex-col px-4 sm:px-6">
            <section class="grid min-h-0 flex-1 content-center items-center gap-4 py-3 lg:grid-cols-2 lg:gap-8 lg:py-4">
                <div class="min-w-0">
                    <h1 class="text-3xl font-bold leading-tight tracking-tight text-primary sm:text-4xl">
                        <center>BUREAU<br></center>
                        <center>Cadastre de Ngor Almadies</center>
                    </h1>
                    <p class="mt-2 max-w-xl text-sm leading-relaxed sm:text-base">
                        Centre des services fiscaux de Ngor Almadies. Programme de gestion de la base de données MB-1. Enregistrez les dossiers,
                        suivez les courriers et consultez la matrice cadastrale ainsi que les plans.
                    </p>

                    <div v-if="canLogin" class="mt-4 flex flex-wrap items-center gap-3">
                        <Link
                            :href="$page.props.auth.user ? route('dashboard') : route('login')"
                            class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-primary to-primary-dark px-5 py-3 text-sm font-semibold text-white shadow-lg transition hover:-translate-y-0.5 hover:shadow-xl"
                        >
                            {{ $page.props.auth.user ? 'Ouvrir le tableau de bord' : "Accéder à l'application" }}
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m0 0-6-6m6 6-6 6" />
                            </svg>
                        </Link>
                    </div>
                </div>

                <div class="min-h-0 overflow-hidden rounded-2xl border border-primary-only bg-white shadow-[0_18px_40px_rgba(97,49,4,0.12)]">
                    <img
                        src="/pageAcceuil.jpg?v=ngor"
                        alt="Carte du Sénégal, pointe de Ngor Almadies dans la région de Dakar"
                        class="h-auto max-h-40 w-full object-contain object-left sm:max-h-48 lg:max-h-56"
                    >
                </div>
            </section>

            <section class="shrink-0 pb-3" aria-labelledby="services-disponibles">
                <div class="overflow-hidden rounded-xl border border-primary-only bg-white shadow-[0_12px_28px_rgba(97,49,4,0.1)]">
                    <div class="border-b border-primary/20 bg-primary px-4 py-2 sm:px-5">
                        <h2 id="services-disponibles" class="text-sm font-semibold text-white">
                            Services disponibles
                        </h2>
                    </div>
                    <dl class="grid grid-cols-2 gap-px bg-primary-only lg:grid-cols-4">
                        <div
                            v-for="service in services"
                            :key="service.title"
                            class="bg-white px-3 py-2 sm:px-4"
                        >
                            <dt class="text-sm font-semibold text-primary">{{ service.title }}</dt>
                            <dd class="mt-0.5 text-xs leading-snug sm:text-sm">{{ service.text }}</dd>
                        </div>
                    </dl>
                </div>
            </section>
        </main>

        <footer class="w-full shrink-0 border-t border-primary/20 bg-primary px-4 py-2.5 text-center text-xs text-primary-form sm:text-sm">
            <p class="font-semibold tracking-wide text-white">Direction Générale des Impôts et des Domaines</p>
            <p class="font-semibold tracking-wide text-white">Centre des services fiscaux de Ngor Almadies</p>
            <p class="mt-1">Cadastre de Ngor Almadies — Programme de gestion de base de données MB-1</p>
        </footer>
    </div>
</template>
