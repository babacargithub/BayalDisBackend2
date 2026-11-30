<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    statistics: Object,
});

const formatAmount = (amount) => {
    return new Intl.NumberFormat('fr-FR').format(amount) + ' F';
};

const plusValues = computed(() => [
    {
        title: 'Plus-value brute',
        amount: props.statistics.gross_plus_value,
        isPositive: props.statistics.gross_plus_value >= 0,
        formula: `Valeur business (${formatAmount(props.statistics.business_value)}) − Fond de roulement (${formatAmount(props.statistics.fond_de_roulement)}) − Dettes fournisseurs (${formatAmount(props.statistics.total_supplier_debts_amount)}) − Emprunts (${formatAmount(props.statistics.total_borrowings_amount)})`,
    },
    {
        title: 'Plus-value nette',
        amount: props.statistics.net_plus_value,
        isPositive: props.statistics.net_plus_value >= 0,
        formula: `Plus-value brute (${formatAmount(props.statistics.gross_plus_value)}) − Comptes de charges, hors amortissement véhicule (${formatAmount(props.statistics.total_operating_expense_accounts_balance)})`,
    },
]);
</script>

<template>
    <Head title="Rapport" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Tableau de bord financier</h2>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                <!-- Hero: Business Value -->
                <v-card color="primary" class="rounded-xl" elevation="4">
                    <v-card-text class="pa-6">
                        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
                            <div>
                                <div class="text-overline text-white opacity-80 mb-1">Valeur actuelle du business</div>
                                <div class="text-h3 font-weight-bold text-white">
                                    {{ formatAmount(statistics.business_value) }}
                                </div>
                                <div class="text-caption text-white opacity-70 mt-1">
                                    Stock entrepôt + Stock tournées + Factures impayées + Caisses
                                </div>
                            </div>
                            <v-icon size="72" color="white" class="opacity-20">mdi-briefcase-variant</v-icon>
                        </div>
                    </v-card-text>
                </v-card>

                <!-- Stock & Caisses Breakdown -->
                <div class="text-subtitle-1 font-weight-medium text-grey-darken-2 px-1">Composition du business</div>
                <v-row>
                    <v-col cols="12" md="3">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-3">
                                    <v-avatar color="blue-lighten-4" size="44">
                                        <v-icon color="blue-darken-2">mdi-warehouse</v-icon>
                                    </v-avatar>
                                    <span class="text-subtitle-2 text-grey-darken-2">Stock entrepôt</span>
                                </div>
                                <div class="text-h5 font-weight-bold text-blue-darken-2">
                                    {{ formatAmount(statistics.warehouse_stock_value) }}
                                </div>
                                <div class="text-caption text-grey mt-1">Valeur des produits en stock</div>
                            </v-card-text>
                        </v-card>
                    </v-col>

                    <v-col cols="12" md="3">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-3">
                                    <v-avatar color="orange-lighten-4" size="44">
                                        <v-icon color="orange-darken-2">mdi-truck-cargo-container</v-icon>
                                    </v-avatar>
                                    <span class="text-subtitle-2 text-grey-darken-2">Stock tournées actives</span>
                                </div>
                                <div class="text-h5 font-weight-bold text-orange-darken-2">
                                    {{ formatAmount(statistics.car_loads_stock_value) }}
                                </div>
                                <div class="text-caption text-grey mt-1">Valeur des chargements en cours</div>
                            </v-card-text>
                        </v-card>
                    </v-col>

                    <v-col cols="12" md="3">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-3">
                                    <v-avatar color="teal-lighten-4" size="44">
                                        <v-icon color="teal-darken-2">mdi-cash-multiple</v-icon>
                                    </v-avatar>
                                    <span class="text-subtitle-2 text-grey-darken-2">Solde des caisses</span>
                                </div>
                                <div class="text-h5 font-weight-bold text-amber-900">
                                    {{ formatAmount(statistics.total_caisses_balance) }}
                                </div>
                                <div class="text-caption text-grey mt-1">Total de tous les comptes de trésorerie</div>
                            </v-card-text>
                        </v-card>
                    </v-col>
                  <v-col cols="12" md="3">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-3">
                                    <v-avatar color="green-lighten-4" size="44">
                                        <v-icon color="green-darken-2">mdi-check-circle</v-icon>
                                    </v-avatar>
                                    <span class="text-subtitle-2 text-grey-darken-2">Avoir réel</span>
                                </div>
                                <div class="text-h5 font-weight-bold text-green-darken-2">
                                    {{ formatAmount(statistics.real_value)}}
                                </div>
                                <div class="text-caption text-grey mt-1">La somme des avoirs réels</div>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>

                <!-- Real Net Value -->
                <v-card class="rounded-xl" elevation="2">
                    <v-card-text class="pa-5">
                        <div class="d-flex align-center gap-3 mb-4">
                            <v-avatar color="green-lighten-4" size="44">
                                <v-icon color="green-darken-2">mdi-file-clock-outline</v-icon>
                            </v-avatar>

                        </div>
                        <div class="text-h5 font-weight-bold text-green-darken-2">
                            {{ formatAmount(statistics.real_net_value) }}
                        </div>
                        <div class="text-caption text-grey mt-1">Montant plus value réel</div>
                    </v-card-text>
                </v-card>
                <!-- Receivables & Liabilities -->
                <v-row>
                    <v-col cols="12" md="4">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-4">
                                    <v-avatar color="red-lighten-4" size="44">
                                        <v-icon color="red-darken-2">mdi-file-clock-outline</v-icon>
                                    </v-avatar>
                                    <div class="text-subtitle-1 font-weight-medium">Dettes clients</div>
                                    <v-spacer />
                                    <v-chip color="red" variant="tonal" size="small">
                                        {{ statistics.total_unpaid_invoices_count }} facture{{ statistics.total_unpaid_invoices_count > 1 ? 's' : '' }}
                                    </v-chip>
                                </div>
                                <div class="text-h5 font-weight-bold text-red-darken-2">
                                    {{ formatAmount(statistics.total_unpaid_invoices_amount) }}
                                </div>
                                <div class="text-caption text-grey mt-1">Montant restant à encaisser</div>
                            </v-card-text>
                        </v-card>
                    </v-col>

                    <v-col cols="12" md="4">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-4">
                                    <v-avatar color="deep-orange-lighten-4" size="44">
                                        <v-icon color="deep-orange-darken-2">mdi-truck-delivery-outline</v-icon>
                                    </v-avatar>
                                    <div class="text-subtitle-1 font-weight-medium">Dettes fournisseurs</div>
                                    <v-spacer />
                                    <v-chip color="deep-orange" variant="tonal" size="small">
                                        {{ statistics.total_unpaid_purchase_invoices_count }} facture{{ statistics.total_unpaid_purchase_invoices_count > 1 ? 's' : '' }}
                                    </v-chip>
                                </div>
                                <div class="text-h5 font-weight-bold text-deep-orange-darken-2">
                                    {{ formatAmount(statistics.total_supplier_debts_amount) }}
                                </div>
                                <div class="text-caption text-grey mt-1">Factures d'achat non payées</div>
                            </v-card-text>
                        </v-card>
                    </v-col>

                    <v-col cols="12" md="4">
                        <v-card class="rounded-xl h-100" elevation="2">
                            <v-card-text class="pa-5">
                                <div class="d-flex align-center gap-3 mb-4">
                                    <v-avatar color="purple-lighten-4" size="44">
                                        <v-icon color="purple-darken-2">mdi-bank-transfer-out</v-icon>
                                    </v-avatar>
                                    <div class="text-subtitle-1 font-weight-medium">Emprunts</div>
                                </div>
                                <div class="text-h5 font-weight-bold text-purple-darken-2">
                                    {{ formatAmount(statistics.total_borrowings_amount) }}
                                </div>
                                <div class="text-caption text-grey mt-1">Montant restant à rembourser</div>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>

                <!-- Gross and Net Plus Value, side by side in equal halves -->
                <v-card class="rounded-xl overflow-hidden" elevation="2">
                    <v-row no-gutters>
                        <v-col
                            v-for="(plusValue, plusValueIndex) in plusValues"
                            :key="plusValue.title"
                            cols="12"
                            md="6"
                            :class="['d-flex', { 'plus-value-divider': plusValueIndex > 0 }]"
                        >
                            <v-sheet :color="plusValue.isPositive ? 'green-lighten-5' : 'red-lighten-5'" class="pa-6 flex-grow-1">
                                <div class="d-flex align-start justify-space-between gap-4">
                                    <div class="text-overline text-grey-darken-1 mb-1">{{ plusValue.title }}</div>
                                    <v-icon size="40" :color="plusValue.isPositive ? 'success' : 'error'" class="opacity-40">
                                        {{ plusValue.isPositive ? 'mdi-trending-up' : 'mdi-trending-down' }}
                                    </v-icon>
                                </div>
                                <div :class="['text-h4 font-weight-bold', plusValue.isPositive ? 'text-success' : 'text-error']">
                                    {{ plusValue.isPositive ? '+' : '' }}{{ formatAmount(plusValue.amount) }}
                                </div>
                                <div class="text-caption text-grey-darken-1 mt-2">{{ plusValue.formula }}</div>
                            </v-sheet>
                        </v-col>
                    </v-row>

                    <v-divider />

                    <div class="d-flex align-center gap-2 px-6 py-3">
                        <v-icon size="18" color="grey">mdi-information-outline</v-icon>
                        <span class="text-caption text-grey-darken-1">
                            Fond de roulement de référence : {{ formatAmount(statistics.fond_de_roulement) }}
                        </span>
                    </div>
                </v-card>

            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.plus-value-divider {
    border-top: 1px solid rgba(0, 0, 0, 0.12);
}

/* Vuetify's md breakpoint: the two halves sit side by side from here on. */
@media (min-width: 960px) {
    .plus-value-divider {
        border-top: 0;
        border-left: 1px solid rgba(0, 0, 0, 0.12);
    }
}
</style>
