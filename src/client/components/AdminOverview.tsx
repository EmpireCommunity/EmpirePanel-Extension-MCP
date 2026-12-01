import { useMessages } from '../messages';
import { useQuery } from '@tanstack/react-query';
import { Card, Spinner } from '@pterodactyl/sdk';
import { getOverview, keys } from '../api';

function Top({ title, rows }: { title: string; rows: { label: string; count: number }[] }) {
    if (rows.length === 0) return null;
    const max = Math.max(...rows.map((r) => r.count), 1);
    return (
        <div className={'emcp:grid emcp:gap-1'}>
            <span className={'emcp:text-sm emcp:font-medium emcp:uppercase'}>{title}</span>
            {rows.slice(0, 8).map((r) => (
                <div key={r.label} className={'emcp:flex emcp:items-center emcp:gap-2 emcp:text-sm'}>
                    <span className={'emcp:w-40 emcp:truncate'}>{r.label}</span>
                    <div className={'emcp:h-2 emcp:flex-1 emcp:rounded-sm emcp:bg-muted'}>
                        <div
                            className={'emcp:h-2 emcp:rounded-sm emcp:bg-primary'}
                            style={{ width: `${(r.count / max) * 100}%` }}
                        />
                    </div>
                    <span className={'emcp:w-12 emcp:text-right'}>{r.count}</span>
                </div>
            ))}
        </div>
    );
}

export default function AdminOverview() {
    const { t } = useMessages();
    const overview = useQuery({ queryKey: keys.adminOverview, queryFn: getOverview });
    const o = overview.data;

    return (
        <Card title={t('admin.overview.title')}>
            {overview.isLoading ? (
                <Spinner centered />
            ) : overview.isError || !o ? (
                <p className={'emcp:m-0 emcp:text-sm'}>{t('common.loading_failed')}</p>
            ) : !o.totals.calls ? (
                <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('admin.overview.empty')}</p>
            ) : (
                <div className={'emcp:grid emcp:gap-4'}>
                    <div className={'emcp:flex emcp:flex-wrap emcp:gap-6'}>
                        <div>
                            <div className={'emcp:text-2xl emcp:font-semibold'}>{o.totals.calls}</div>
                            <div className={'emcp:text-sm emcp:text-muted-foreground'}>{t('admin.overview.total')}</div>
                        </div>
                        <div>
                            <div className={'emcp:text-2xl emcp:font-semibold'}>{o.totals.errors}</div>
                            <div className={'emcp:text-sm emcp:text-muted-foreground'}>{t('admin.overview.failed')}</div>
                        </div>
                        <div>
                            <div className={'emcp:text-2xl emcp:font-semibold'}>{o.totals.active_users}</div>
                            <div className={'emcp:text-sm emcp:text-muted-foreground'}>{t('admin.overview.active_users')}</div>
                        </div>
                    </div>
                    <Top title={t('admin.overview.per_day')} rows={[...(o.per_day ?? [])].reverse().map((d) => ({ label: d.date, count: d.total }))} />
                    <Top title={t('admin.overview.per_tool')} rows={(o.per_tool ?? []).map((d) => ({ label: d.tool, count: d.total }))} />
                    <Top title={t('admin.overview.per_user')} rows={(o.per_user ?? []).map((d) => ({ label: d.username, count: d.total }))} />
                </div>
            )}
        </Card>
    );
}
