import { usePage } from '@inertiajs/react';
import NavList from '@/Shell/Components/NavList';
import Page from '@/Shell/Components/Page';
import { settingsItems } from '@/Shell/Components/shell-nav';

export default function SettingsIndex() {
    const { passwordSignIn } = usePage().props;

    return (
        <Page
            tier="prose"
            title="Settings"
            documentTitle="Settings"
            backChevron
        >
            <NavList items={settingsItems(passwordSignIn)} />
        </Page>
    );
}
