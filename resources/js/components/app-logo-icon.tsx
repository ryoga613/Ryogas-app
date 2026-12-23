import { SVGAttributes } from 'react';

// リョウガズのロゴ（家の形）。evenodd：重なったところを抜くので、ドアの部分は後ろの色が見える
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg aria-hidden="true" {...props} viewBox="3 3 24 24" xmlns="http://www.w3.org/2000/svg">
            <path fillRule="evenodd" clipRule="evenodd" d="M3 13 15 3l12 10v14H3zM12 27v-9h6v9z" />
        </svg>
    );
}
