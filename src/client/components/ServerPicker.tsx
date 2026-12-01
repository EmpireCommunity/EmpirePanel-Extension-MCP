import { Checkbox } from '@pterodactyl/sdk';
import type { StateServer } from '../api';
import { checkedSet, toggleAll, toggleServer, type SelectionState } from '../serverSelection';

interface Props {
    servers: StateServer[];
    value: SelectionState;
    onChange: (value: SelectionState) => void;
    disabled?: boolean;
    labels: { all: string; allHint: string; owner: string; none: string };
}

export default function ServerPicker({ servers, value, onChange, disabled, labels }: Props) {
    const ids = servers.map((s) => s.identifier);
    const checked = checkedSet(value, ids);

    return (
        <div className={'emcp:grid emcp:gap-2'}>
            <label className={'emcp:flex emcp:items-start emcp:gap-3 emcp:font-medium'}>
                <Checkbox
                    checked={value.all_servers}
                    disabled={disabled}
                    aria-label={labels.all}
                    onChange={(c) => onChange(toggleAll(c, ids))}
                />
                <span>
                    {labels.all}
                    <span className={'emcp:block emcp:text-sm emcp:font-normal emcp:text-muted-foreground'}>
                        {labels.allHint}
                    </span>
                </span>
            </label>
            <div className={'emcp:grid emcp:gap-2 emcp:border-t emcp:border-border emcp:pt-2'}>
                {servers.length === 0 && (
                    <p className={'emcp:text-sm emcp:text-muted-foreground'}>{labels.none}</p>
                )}
                {servers.map((server) => (
                    <label key={server.identifier} className={'emcp:flex emcp:items-center emcp:gap-3'}>
                        <Checkbox
                            checked={checked.has(server.identifier)}
                            disabled={disabled}
                            aria-label={server.name}
                            onChange={(c) => onChange(toggleServer(value, ids, server.identifier, c))}
                        />
                        <span>{server.name}</span>
                        {server.owner && (
                            <span className={'emcp:text-xs emcp:text-muted-foreground'}>({labels.owner})</span>
                        )}
                    </label>
                ))}
            </div>
        </div>
    );
}
