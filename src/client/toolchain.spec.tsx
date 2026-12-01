import { expect, test } from 'vitest';
import manifest from '../../extension.json';

test('manifest declares the ui prefix and screens the build expects', () => {
    expect(manifest.id).toBe('empire-mcp');
    expect(manifest.ui.prefix).toBe('emcp');
    expect(manifest.ui.screens.map((screen) => screen.id)).toEqual(['account-mcp', 'account-mcp-authorize', 'admin-mcp']);
});
