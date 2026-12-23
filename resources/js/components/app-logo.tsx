import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center">
                <AppLogoIcon className="text-sidebar-primary size-6 fill-current" />
            </div>
            <span className="truncate text-lg font-extrabold">リョウガズ</span>
        </>
    );
}
