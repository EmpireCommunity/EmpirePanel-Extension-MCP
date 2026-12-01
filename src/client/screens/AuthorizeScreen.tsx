import { useMessages } from '../messages';
import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import {
    Alert,
    Button,
    Card,
    PageContentBlock,
    Spinner,
    toast,
    httpErrorToHuman,
    usePanelLocation,
    type ScreenComponentProps,
} from '@pterodactyl/sdk';
import { answerRequest, getAuthorizeRequest, getState, isAbsoluteUrl, keys } from '../api';

export function summarize(
    state: { prefs: { enabled: boolean; all_servers: boolean; servers: string[]; level: string; groups: string[] }; admin: { enabled_groups: string[]; max_level: string } },
    t: (key: string, values?: Record<string, string | number>) => string
): string[] {
    const { prefs, admin } = state;
    const levels = ['read', 'standard', 'full'];
    const level = levels[Math.min(levels.indexOf(prefs.level), levels.indexOf(admin.max_level))] ?? prefs.level;
    const groups = prefs.groups.filter((g) => admin.enabled_groups.includes(g));
    if (!prefs.enabled || groups.length === 0 || (!prefs.all_servers && prefs.servers.length === 0)) {
        return [t('authorize.can_none')];
    }
    return [
        prefs.all_servers ? t('authorize.can_servers_all') : t('authorize.can_servers_some', { count: prefs.servers.length }),
        t('authorize.can_level', { level: t(`levels.${level}`) }),
        t('authorize.can_groups', { groups: groups.map((g) => t(`groups.${g}`)).join(', ') }),
    ];
}

export default function AuthorizeScreen({ data }: ScreenComponentProps) {
    const { t, ready } = useMessages();
    const location = usePanelLocation();
    const id = data?.params?.request ?? location.params.request ?? '';
    const [finished, setFinished] = useState(false);

    const request = useQuery({
        queryKey: keys.request(id),
        queryFn: () => getAuthorizeRequest(id),
        enabled: id !== '',
        retry: false,
    });
    const state = useQuery({ queryKey: keys.state, queryFn: getState });

    const answer = useMutation({
        mutationFn: (action: 'approve' | 'deny') => answerRequest(id, action),
        onSuccess: ({ redirect_to }) => {
            if (isAbsoluteUrl(redirect_to)) {
                setFinished(true);
                window.location.assign(redirect_to);
            } else {
                toast.error(t('authorize.redirect_invalid'));
            }
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });

    if (!ready) {
        return (
            <PageContentBlock>
                <Spinner centered />
            </PageContentBlock>
        );
    }

    const busy = answer.isPending || finished;
    const canApprove = request.data?.can_approve === true && request.data.allowed;

    return (
        <PageContentBlock title={t('authorize.title')}>
            <div className={'emcp:mx-auto emcp:grid emcp:max-w-xl emcp:gap-4'}>
                {request.isLoading ? (
                    <Spinner centered />
                ) : request.isError || !request.data ? (
                    <Alert type={'warning'}>{t('authorize.expired')}</Alert>
                ) : (
                    <Card title={t('authorize.title')}>
                        <div className={'emcp:grid emcp:gap-4'}>
                            <p className={'emcp:m-0 emcp:text-lg emcp:font-medium'}>
                                {t('authorize.intro', { client: request.data.client_name })}
                            </p>
                            <div className={'emcp:grid emcp:gap-1 emcp:rounded-md emcp:border emcp:border-border emcp:p-3'}>
                                <span className={'emcp:text-sm emcp:text-muted-foreground'}>{t('authorize.return_to')}</span>
                                <code className={'emcp:break-all emcp:text-lg emcp:font-semibold'}>{request.data.redirect_host}</code>
                                <span className={'emcp:text-sm emcp:text-muted-foreground'}>
                                    {t(`authorize.kind_${request.data.redirect_kind}`)}
                                </span>
                            </div>
                            {request.data.redirect_kind === 'web' && (
                                <Alert type={'warning'}>
                                    {t('authorize.web_warning', { host: request.data.redirect_host })}
                                </Alert>
                            )}
                            <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('authorize.name_warning')}</p>
                            <Alert type={'warning'}>{t('authorize.only_if')}</Alert>
                            {request.data.reconnect && (
                                <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('authorize.reconnect')}</p>
                            )}
                            {!request.data.can_approve && (
                                <Alert type={'danger'}>{request.data.reason || t('authorize.cannot_approve')}</Alert>
                            )}

                            {state.data && (
                                <div className={'emcp:grid emcp:gap-1'}>
                                    <span className={'emcp:font-medium'}>{t('authorize.can_title')}</span>
                                    <ul className={'emcp:m-0 emcp:grid emcp:gap-1 emcp:pl-5'}>
                                        {summarize(state.data, t).map((line) => (
                                            <li key={line}>{line}</li>
                                        ))}
                                    </ul>
                                    <span className={'emcp:text-sm emcp:text-muted-foreground'}>{t('authorize.change')}</span>
                                </div>
                            )}

                            <div className={'emcp:flex emcp:flex-wrap emcp:justify-end emcp:gap-3'}>
                                <Button.Danger isSecondary disabled={busy} onClick={() => answer.mutate('deny')}>
                                    {t('authorize.deny')}
                                </Button.Danger>
                                <Button
                                    color={'primary'}
                                    disabled={!canApprove}
                                    isLoading={busy}
                                    onClick={() => answer.mutate('approve')}
                                >
                                    {t('authorize.approve')}
                                </Button>
                            </div>
                        </div>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
