import { useMemo, useState } from 'react';
import { Badge, Button, Card, useExtensionTranslation } from '@pterodactyl/sdk';
import { GROUPS, type McpState, type ToolInfo } from '../api';

/** Groups in display order; unknown groups (newer backend) go last. */
export function groupTools(tools: ToolInfo[], showRootOnly: boolean): [string, ToolInfo[]][] {
    const by = new Map<string, ToolInfo[]>();
    for (const tool of tools) {
        if (tool.root_only && !showRootOnly) continue;
        by.set(tool.group, [...(by.get(tool.group) ?? []), tool]);
    }
    const order = (g: string) => {
        const i = (GROUPS as readonly string[]).indexOf(g);
        return i === -1 ? GROUPS.length : i;
    };
    return [...by.entries()].sort((a, b) => order(a[0]) - order(b[0]));
}

export default function ToolsCard({ state }: { state: McpState }) {
    const { t } = useExtensionTranslation('messages');
    const [open, setOpen] = useState(false);
    const tools = state.tools;
    // Root-only tools are shown only to root admins. The backend already hides them for everyone else.
    const groups = useMemo(() => groupTools(tools ?? [], state.is_root_admin !== false), [tools, state.is_root_admin]);

    if (!tools) return null;
    const total = groups.reduce((n, [, list]) => n + list.length, 0);

    return (
        <Card title={t('account.tools.title')}>
            <div className={'emcp:grid emcp:gap-3'}>
                <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('account.tools.intro')}</p>
                <div>
                    <Button
                        size={'small'}
                        isSecondary
                        color={'grey'}
                        aria-expanded={open}
                        onClick={() => setOpen((v) => !v)}
                    >
                        {open ? t('account.tools.hide') : t('account.tools.show', { count: total })}
                    </Button>
                </div>
                {open &&
                    (total === 0 ? (
                        <p className={'emcp:m-0 emcp:text-muted-foreground'}>{t('account.tools.empty')}</p>
                    ) : (
                        groups.map(([group, list]) => (
                            <details key={group} className={'emcp:rounded-md emcp:border emcp:border-border emcp:p-3'}>
                                <summary className={'emcp:cursor-pointer emcp:font-medium'}>
                                    {t(`groups.${group}`)} ({list.length})
                                </summary>
                                {group === 'admin' && (
                                    <p className={'emcp:mt-2 emcp:mb-0 emcp:text-sm emcp:text-muted-foreground'}>
                                        {t('groups_hint.admin')}
                                    </p>
                                )}
                                <ul className={'emcp:m-0 emcp:mt-3 emcp:grid emcp:list-none emcp:gap-3 emcp:p-0'}>
                                    {list.map((tool) => (
                                        <li key={tool.name} className={'emcp:grid emcp:gap-1'}>
                                            <div className={'emcp:flex emcp:flex-wrap emcp:items-center emcp:gap-2'}>
                                                <code className={'emcp:text-sm'}>{tool.name}</code>
                                                <Badge tone={'neutral'} variant={'soft'}>
                                                    {t(`account.tools.level_${tool.level}`)}
                                                </Badge>
                                                {tool.mutates && (
                                                    <Badge tone={'warning'} variant={'soft'}>
                                                        {t('account.tools.asks_confirm')}
                                                    </Badge>
                                                )}
                                                {tool.root_only && (
                                                    <Badge tone={'danger'} variant={'soft'}>
                                                        {t('account.tools.root_only')}
                                                    </Badge>
                                                )}
                                            </div>
                                            <span className={'emcp:text-sm emcp:text-muted-foreground'}>
                                                {tool.description}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        ))
                    ))}
            </div>
        </Card>
    );
}
