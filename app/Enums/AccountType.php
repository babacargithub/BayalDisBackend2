<?php

namespace App\Enums;

enum AccountType: string
{
    /**
     * Main pool holding the remaining proceeds after commissions and cost allocations.
     * Used to fund merchandise repurchases. Exactly one instance exists company-wide.
     */
    case MerchandiseSales = 'MERCHANDISE_SALES';

    /**
     * Accumulated depreciation reserve for a specific vehicle.
     * One instance per vehicle.
     */
    case VehicleDepreciation = 'VEHICLE_DEPRECIATION';

    /**
     * Insurance premium reserve for a specific vehicle.
     * One instance per vehicle.
     */
    case VehicleInsurance = 'VEHICLE_INSURANCE';

    /**
     * Repair savings reserve for a specific vehicle.
     * One instance per vehicle.
     */
    case VehicleRepairReserve = 'VEHICLE_REPAIR_RESERVE';

    /**
     * Routine maintenance reserve for a specific vehicle.
     * One instance per vehicle.
     */
    case VehicleMaintenance = 'VEHICLE_MAINTENANCE';

    /**
     * Fuel cost reserve for a specific vehicle.
     * One instance per vehicle.
     */
    case VehicleFuel = 'VEHICLE_FUEL';

    /**
     * Driver salary reserve for a specific vehicle.
     * One instance per vehicle.
     */
    case VehicleDriverSalary = 'VEHICLE_DRIVER_SALARY';

    /**
     * Accumulated commissions owed to a specific commercial.
     * One instance per commercial.
     */
    case CommercialCommission = 'COMMERCIAL_COMMISSION';

    /**
     * Tracks cash physically held by a commercial pending versement to the main caisse.
     * Balance must always equal the commercial's caisse balance.
     * One instance per commercial.
     */
    case CommercialCollected = 'COMMERCIAL_COLLECTED';

    /**
     * Reserve for a specific recurring fixed cost (rent, electricity, etc.).
     */
    case FixedCost = 'FIXED_COST';

    /**
     * Accumulated net daily profits (revenue minus commissions and all operating costs).
     * Credited at each day-close with the net profit for that day.
     * Exactly one instance exists company-wide.
     */
    case Profit = 'PROFIT';

    /**
     * General business-running account not tied to a vehicle or commercial.
     * Examples: loans ("Emprunt"), rent, utilities, caution deposits, etc.
     * The account's name column carries the specific purpose.
     */
    case Management = 'MANAGEMENT';

    public function label(): string
    {
        return match ($this) {
            self::MerchandiseSales => 'Vente marchandises',
            self::VehicleDepreciation => 'Amortissement véhicule',
            self::VehicleInsurance => 'Réserve assurance',
            self::VehicleRepairReserve => 'Réserve réparation',
            self::VehicleMaintenance => 'Entretien véhicule',
            self::VehicleFuel => 'Carburant',
            self::VehicleDriverSalary => 'Salaire chauffeur',
            self::CommercialCommission => 'Commission commercial',
            self::CommercialCollected => 'Encaissements en attente',
            self::FixedCost => 'Charge fixe',
            self::Profit => 'Bénéfice net',
            self::Management => 'Compte de gestion',
        };
    }

    /**
     * Whether the balance of this account is money set aside to pay a running expense,
     * and therefore not part of the business's net plus value.
     *
     * Vehicle depreciation is deliberately not an expense here: it stays in the net plus value.
     */
    public function isOperatingExpense(): bool
    {
        return match ($this) {
            self::VehicleInsurance,
            self::VehicleRepairReserve,
            self::VehicleMaintenance,
            self::VehicleFuel,
            self::VehicleDriverSalary,
            self::CommercialCommission,
            self::FixedCost => true,
            self::VehicleDepreciation,
            self::MerchandiseSales,
            self::CommercialCollected,
            self::Profit,
            self::Management => false,
        };
    }

    public function requiresVehicle(): bool
    {
        return in_array($this, [
            self::VehicleDepreciation,
            self::VehicleInsurance,
            self::VehicleRepairReserve,
            self::VehicleMaintenance,
            self::VehicleFuel,
            self::VehicleDriverSalary,
        ], strict: true);
    }

    public function requiresCommercial(): bool
    {
        return in_array($this, [
            self::CommercialCommission,
            self::CommercialCollected,
        ], strict: true);
    }
}
