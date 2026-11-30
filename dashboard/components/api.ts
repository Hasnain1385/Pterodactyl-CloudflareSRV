import http from '@/api/http';

export interface SrvStatusResponse {
    configured: boolean;
    eligible: boolean;
    can_edit: boolean;
    join_address: string | null;
    subdomain: string | null;
    domain: string | null;
    service: string | null;
    protocol: string | null;
    srv_fqdn: string | null;
    target: string | null;
    port: number | null;
    fallback_address: string;
    is_custom: boolean;
    synced: boolean;
    last_error: string | null;
    last_synced_at: string | null;
    min_length: number;
    max_length: number;
}

export const getServerSrv = async (serverId: string): Promise<SrvStatusResponse> => {
    const { data } = await http.get<SrvStatusResponse>(
        `/api/client/extensions/cloudflaresrv/servers/${encodeURIComponent(serverId)}`
    );
    return data;
};

export const updateServerSrv = async (serverId: string, subdomain: string): Promise<SrvStatusResponse> => {
    const { data } = await http.put<SrvStatusResponse>(
        `/api/client/extensions/cloudflaresrv/servers/${encodeURIComponent(serverId)}`,
        { subdomain }
    );
    return data;
};

export const resetServerSrv = async (serverId: string): Promise<SrvStatusResponse> => {
    const { data } = await http.post<SrvStatusResponse>(
        `/api/client/extensions/cloudflaresrv/servers/${encodeURIComponent(serverId)}/reset`
    );
    return data;
};

export const extractApiError = (error: unknown): string => {
    const err = error as {
        response?: {
            data?: {
                errors?: Array<{ detail?: string }>;
                message?: string;
            };
        };
        message?: string;
    };

    const detail = err?.response?.data?.errors?.[0]?.detail;
    if (detail) return detail;
    if (err?.response?.data?.message) return err.response.data.message;
    if (err?.message) return err.message;
    return 'An unexpected error occurred while communicating with the panel.';
};
