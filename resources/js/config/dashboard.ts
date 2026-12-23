/**
 * Shared presentation contract for database-backed dashboard KPI cards.
 * Dashboard values are supplied by DashboardService; this file intentionally
 * contains no seeded/demo metric values.
 */
export type Kpi = {
    label: string;
    value: string;
    change: string;
    positive: boolean;
    icon: string;
    tone: 'green' | 'blue' | 'purple' | 'orange';
    spark: number[];
    comparisonLabel?: string;
};
