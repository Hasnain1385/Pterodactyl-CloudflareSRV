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
    raw_addresses: string[];
    is_custom: boolean;
    synced: boolean;
    last_error: string | null;
    last_synced_at: string | null;
    min_length: number;
    max_length: number;
}

export interface ServerListSrvEntry {
    join_address: string;
    raw_addresses: string[];
}

export interface ServerListSrvResponse {
    configured: boolean;
    servers: Record<string, ServerListSrvEntry>;
}

export const listServerSrvs = async (): Promise<ServerListSrvResponse> => {
    const { data } = await http.get<ServerListSrvResponse>('/api/client/extensions/cloudflaresrv/servers');
    return data;
};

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

export const copyToClipboard = async (text: string): Promise<boolean> => {
    if (!text) return false;
    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch {
        // Fall back to execCommand below.
    }

    try {
        const el = document.createElement('textarea');
        el.value = text;
        el.setAttribute('readonly', '');
        el.style.position = 'fixed';
        el.style.opacity = '0';
        document.body.appendChild(el);
        el.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(el);
        return ok;
    } catch {
        return false;
    }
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
