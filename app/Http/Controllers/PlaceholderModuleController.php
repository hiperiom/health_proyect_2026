<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlaceholderModuleController extends Controller
{
    /**
     * Unimplemented HIS menu items mapped to their empty Vue page components.
     *
     * @var array<string, array{component: string, title: string}>
     */
    public const MODULES = [
        // Dashboard
        'clinical-indicators' => [
            'component' => 'clinical_indicators/Index',
            'title' => 'Indicadores Clínicos y Ocupación',
        ],
        'financial-indicators' => [
            'component' => 'financial_indicators/Index',
            'title' => 'Indicadores Financieros',
        ],

        // Admisión y Recepción
        'patient-registration' => [
            'component' => 'patient_registration/Index',
            'title' => 'Registro de Pacientes',
        ],
        'budgets' => [
            'component' => 'budgets/Index',
            'title' => 'Presupuestos',
        ],
        'hospital-census' => [
            'component' => 'hospital_census/Index',
            'title' => 'Censo Hospitalario (Mapa de Camas)',
        ],

        // Área Clínica (Asistencial)
        'operating-room' => [
            'component' => 'operating_room/Index',
            'title' => 'Quirófano y Programación Quirúrgica',
        ],
        'intensive-care-unit' => [
            'component' => 'intensive_care_unit/Index',
            'title' => 'Unidad de Cuidados Intensivos (UCI)',
        ],

        // Servicios de Apoyo Diagnóstico
        'clinical-laboratory' => [
            'component' => 'clinical_laboratory/Index',
            'title' => 'Laboratorio Clínico',
        ],
        'imaging-radiology' => [
            'component' => 'imaging_radiology/Index',
            'title' => 'Imagenología y Radiología',
        ],
        'blood-bank' => [
            'component' => 'blood_bank/Index',
            'title' => 'Banco de Sangre',
        ],
        'pathology' => [
            'component' => 'pathology/Index',
            'title' => 'Anatomía Patológica',
        ],
        'rehabilitation-physiotherapy' => [
            'component' => 'rehabilitation_physiotherapy/Index',
            'title' => 'Rehabilitación y Fisioterapia',
        ],

        // Farmacia e Inventarios
        'patient-dispensing' => [
            'component' => 'patient_dispensing/Index',
            'title' => 'Dispensación a Pacientes',
        ],
        'retail-pharmacy' => [
            'component' => 'retail_pharmacy/Index',
            'title' => 'Farmacia Venta al Público',
        ],
        'warehouses-stock' => [
            'component' => 'warehouses_stock/Index',
            'title' => 'Almacenes y Stock',
        ],
        'supply-kits' => [
            'component' => 'supply_kits/Index',
            'title' => 'Kits y Paquetes de Insumos',
        ],
        'batch-expiry-control' => [
            'component' => 'batch_expiry_control/Index',
            'title' => 'Control de Lotes y Vencimientos',
        ],
        'controlled-medications' => [
            'component' => 'controlled_medications/Index',
            'title' => 'Medicamentos Controlados',
        ],
        'purchases-requisitions' => [
            'component' => 'purchases_requisitions/Index',
            'title' => 'Compras y Requisiciones',
        ],

        // Facturación y Seguros
        'cashier-pos' => [
            'component' => 'cashier_pos/Index',
            'title' => 'Caja y Punto de Venta',
        ],
        'patient-receivables' => [
            'component' => 'patient_receivables/Index',
            'title' => 'Cuentas por Cobrar Pacientes',
        ],
        'insurers-agreements' => [
            'component' => 'insurers_agreements/Index',
            'title' => 'Gestión de Aseguradoras y Convenios',
        ],
        'guarantee-letters' => [
            'component' => 'guarantee_letters/Index',
            'title' => 'Cartas Avales y Autorizaciones',
        ],
        'medical-billing-audit' => [
            'component' => 'medical_billing_audit/Index',
            'title' => 'Auditoría de Cuentas Médicas',
        ],
        'insurance-billing' => [
            'component' => 'insurance_billing/Index',
            'title' => 'Facturación a Seguros',
        ],

        // Honorarios Médicos
        'medical-contracts' => [
            'component' => 'medical_contracts/Index',
            'title' => 'Contratos Médicos',
        ],
        'fee-calculation' => [
            'component' => 'fee_calculation/Index',
            'title' => 'Cálculo de Honorarios',
        ],
        'fee-settlements' => [
            'component' => 'fee_settlements/Index',
            'title' => 'Liquidación y Pagos',
        ],

        // Finanzas y Contabilidad
        'accounts-payable' => [
            'component' => 'accounts_payable/Index',
            'title' => 'Cuentas por Pagar (Proveedores)',
        ],
        'banks-reconciliation' => [
            'component' => 'banks_reconciliation/Index',
            'title' => 'Bancos y Conciliación',
        ],
        'general-accounting' => [
            'component' => 'general_accounting/Index',
            'title' => 'Contabilidad General',
        ],
        'cost-centers' => [
            'component' => 'cost_centers/Index',
            'title' => 'Centros de Costo',
        ],
        'fixed-assets-biomedical' => [
            'component' => 'fixed_assets_biomedical/Index',
            'title' => 'Activos Fijos y Equipos Biomédicos',
        ],
        'taxes-withholdings' => [
            'component' => 'taxes_withholdings/Index',
            'title' => 'Impuestos y Retenciones',
        ],

        // Servicios Generales y Hotelería
        'nutrition-diets' => [
            'component' => 'nutrition_diets/Index',
            'title' => 'Nutrición y Dietas',
        ],
        'biomedical-maintenance' => [
            'component' => 'biomedical_maintenance/Index',
            'title' => 'Mantenimiento Biomédico e Infraestructura',
        ],
        'cleaning-disinfection' => [
            'component' => 'cleaning_disinfection/Index',
            'title' => 'Limpieza y Desinfección',
        ],
        'laundry-linens' => [
            'component' => 'laundry_linens/Index',
            'title' => 'Lavandería y Lencería',
        ],
        'ambulance-management' => [
            'component' => 'ambulance_management/Index',
            'title' => 'Gestión de Ambulancias',
        ],

        // Talento Humano
        'employees-files' => [
            'component' => 'employees_files/Index',
            'title' => 'Empleados y Expedientes',
        ],
        'payroll' => [
            'component' => 'payroll/Index',
            'title' => 'Nómina',
        ],

        // Reportes y Analítica
        'epidemiological-reports' => [
            'component' => 'epidemiological_reports/Index',
            'title' => 'Reportes Epidemiológicos y Legales',
        ],
        'financial-reports' => [
            'component' => 'financial_reports/Index',
            'title' => 'Reportes Financieros',
        ],
        'operational-reports' => [
            'component' => 'operational_reports/Index',
            'title' => 'Reportes Operativos y de Inventario',
        ],

        // Configuración y Seguridad
        'services-tariffs' => [
            'component' => 'services_tariffs/Index',
            'title' => 'Catálogo de Servicios y Baremos',
        ],
        'system-parameters' => [
            'component' => 'system_parameters/Index',
            'title' => 'Parámetros del Sistema',
        ],
    ];

    public function __invoke(Request $request): Response
    {
        $slug = (string) $request->route()?->defaults['placeholderSlug'];

        if (! isset(self::MODULES[$slug])) {
            abort(404);
        }

        return Inertia::render(self::MODULES[$slug]['component']);
    }
}
