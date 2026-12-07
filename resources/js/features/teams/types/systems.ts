import type { ParameterCategory } from '@/shared/types';

export type ParameterData = {
    id: number | null;
    name: string;
    code: string | null;
    tag: string | null;
    category: ParameterCategory | null;
    unit: string | null;
    decimals: number;
    sort_order: number;
    is_active: boolean;
    ewma_lambda: number;
    ewma_level: number;
    alert_1_min: number | null;
    alert_1_max: number | null;
    alert_2_min: number | null;
    alert_2_max: number | null;
    alert_3_min: number | null;
    alert_3_max: number | null;
    alert_4_min: number | null;
    alert_4_max: number | null;
};

export type SystemData = {
    id: number | null;
    name: string;
    is_active: boolean;
    sort_order: number;
    parameters: ParameterData[];
};

export type ParameterFormItem = ParameterData & {
    clientKey: string;
};

export type SystemFormItem = Omit<SystemData, 'parameters'> & {
    clientKey: string;
    parameters: ParameterFormItem[];
};
