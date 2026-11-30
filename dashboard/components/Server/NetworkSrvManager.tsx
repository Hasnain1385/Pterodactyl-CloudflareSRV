import React, { useCallback, useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCheck, faCopy, faGlobe, faSpinner, faUndo } from '@fortawesome/free-solid-svg-icons';
import { ServerContext } from '@/state/server';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { extractApiError, getServerSrv, resetServerSrv, SrvStatusResponse, updateServerSrv } from '../api';

const SUBDOMAIN_PATTERN = /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/;

const NetworkSrvManager: React.FC = () => {
    const serverId = ServerContext.useStoreState((state) => state.server.data?.id);
    const [data, setData] = useState<SrvStatusResponse | null>(null);
    const [loading, setLoading] = useState<boolean>(true);
    const [saving, setSaving] = useState<boolean>(false);
    const [subdomain, setSubdomain] = useState<string>('');
    const [error, setError] = useState<string | null>(null);
    const [success, setSuccess] = useState<string | null>(null);

    const loadStatus = useCallback(async () => {
        if (!serverId) return;
        setLoading(true);
        try {
            const res = await getServerSrv(serverId);
            setData(res);
            setSubdomain(res.subdomain || '');
            setError(null);
        } catch (err) {
            setError(extractApiError(err));
        } finally {
            setLoading(false);
        }
    }, [serverId]);

    useEffect(() => {
        loadStatus();
    }, [loadStatus]);

    if (loading || !data || !data.configured || !data.eligible) {
        return null;
    }

    const normalizedInput = subdomain.trim().toLowerCase();
    const isValidFormat =
        normalizedInput.length >= data.min_length &&
        normalizedInput.length <= data.max_length &&
        SUBDOMAIN_PATTERN.test(normalizedInput);

    const handleSave = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!serverId) return;

        setError(null);
        setSuccess(null);

        if (!isValidFormat) {
            setError(
                `Subdomain must be ${data.min_length}-${data.max_length} characters using only lowercase letters, numbers, and hyphens.`
            );
            return;
        }

        setSaving(true);
        try {
            const updated = await updateServerSrv(serverId, normalizedInput);
            setData(updated);
            setSubdomain(updated.subdomain || normalizedInput);
            setSuccess(`Primary join address updated to ${updated.join_address}.`);
        } catch (err) {
            setError(extractApiError(err));
        } finally {
            setSaving(false);
        }
    };

    const handleReset = async () => {
        if (!serverId) return;

        setError(null);
        setSuccess(null);
        setSaving(true);
        try {
            const updated = await resetServerSrv(serverId);
            setData(updated);
            setSubdomain(updated.subdomain || '');
            setSuccess(`Join address reset to ${updated.join_address}.`);
        } catch (err) {
            setError(extractApiError(err));
        } finally {
            setSaving(false);
        }
    };

    return (
        <div>
            <div className={'cfsrv-card cfsrv-card--network'}>
                <div className={'cfsrv-header'}>
                    <div className={'cfsrv-title'}>
                        <FontAwesomeIcon icon={faGlobe} />
                        <span>Primary Connection Address (Custom SRV)</span>
                    </div>
                    <div style={{ display: 'flex', gap: '0.4rem', alignItems: 'center' }}>
                        <span className={'cfsrv-badge cfsrv-badge--primary'}>Primary</span>
                        {data.is_custom && <span className={'cfsrv-badge cfsrv-badge--custom'}>Custom</span>}
                        {!data.synced && <span className={'cfsrv-badge cfsrv-badge--warn'}>Sync Pending</span>}
                    </div>
                </div>

                {data.join_address && (
                    <CopyOnClick text={data.join_address}>
                        <div className={'cfsrv-address-box'} title={'Click to copy primary join address'}>
                            <span className={'cfsrv-address-text'}>{data.join_address}</span>
                            <FontAwesomeIcon icon={faCopy} className={'text-neutral-400'} />
                        </div>
                    </CopyOnClick>
                )}

                <div className={'cfsrv-submeta'}>
                    <span>
                        {data.fallback_address ? (
                            <>
                                Fallback Secondary: <code>{data.fallback_address}</code>
                            </>
                        ) : (
                            'No fallback allocation'
                        )}
                    </span>
                    {data.srv_fqdn && data.target && data.port && (
                        <span>
                            SRV: <code>{data.srv_fqdn}</code> &rarr;{' '}
                            <code>
                                0 0 {data.port} {data.target}
                            </code>
                        </span>
                    )}
                </div>

                {data.last_error && (
                    <div className={'cfsrv-alert cfsrv-alert--error'}>DNS Sync Error: {data.last_error}</div>
                )}

                {data.can_edit && (
                    <form onSubmit={handleSave}>
                        <div className={'cfsrv-form-row'}>
                            <div className={'cfsrv-input-group'}>
                                <input
                                    type={'text'}
                                    className={'cfsrv-input'}
                                    value={subdomain}
                                    onChange={(e) => setSubdomain(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))}
                                    placeholder={'my-server'}
                                    maxLength={data.max_length}
                                    disabled={saving}
                                    aria-label={'Custom subdomain'}
                                />
                                <span className={'cfsrv-domain-suffix'}>.{data.domain}</span>
                            </div>

                            <button
                                type={'submit'}
                                className={'cfsrv-btn cfsrv-btn--primary'}
                                disabled={saving || !isValidFormat || normalizedInput === data.subdomain}
                            >
                                <FontAwesomeIcon icon={saving ? faSpinner : faCheck} spin={saving} />
                                <span>{saving ? 'Saving...' : 'Save Address'}</span>
                            </button>

                            {data.is_custom && (
                                <button
                                    type={'button'}
                                    className={'cfsrv-btn cfsrv-btn--secondary'}
                                    onClick={handleReset}
                                    disabled={saving}
                                    title={'Reset to server-name address'}
                                >
                                    <FontAwesomeIcon icon={faUndo} />
                                    <span>Reset</span>
                                </button>
                            )}
                        </div>
                    </form>
                )}

                {error && <div className={'cfsrv-alert cfsrv-alert--error'}>{error}</div>}
                {success && <div className={'cfsrv-alert cfsrv-alert--success'}>{success}</div>}
            </div>

            <div className={'cfsrv-secondary-heading'}>Fallback Allocations (Secondary)</div>
        </div>
    );
};

export default NetworkSrvManager;
