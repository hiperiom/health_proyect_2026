export type PasswordRequirementKey =
    | 'minLength'
    | 'uppercase'
    | 'lowercase'
    | 'number'
    | 'special'
    | 'matches';

export interface PasswordRequirement {
    key: PasswordRequirementKey;
    label: string;
    met: boolean;
}

export type PasswordStrengthLevel = 'empty' | 'weak' | 'medium' | 'strong';

export interface PasswordStrengthResult {
    requirements: PasswordRequirement[];
    score: number;
    maxScore: number;
    ratio: number;
    level: PasswordStrengthLevel;
    allStrengthMet: boolean;
    matchesConfirmation: boolean;
    isReady: boolean;
}

const UPPERCASE_REGEX = /\p{Lu}/u;
const LOWERCASE_REGEX = /\p{Ll}/u;
const NUMBER_REGEX = /\p{N}/u;
const SPECIAL_REGEX = /[\p{S}\p{P}]/u;

export function evaluatePasswordStrength(
    password: string,
    confirmation = '',
): PasswordStrengthResult {
    const minLengthMet = password.length >= 8;
    const uppercaseMet = UPPERCASE_REGEX.test(password);
    const lowercaseMet = LOWERCASE_REGEX.test(password);
    const numberMet = NUMBER_REGEX.test(password);
    const specialMet = SPECIAL_REGEX.test(password);
    const matchesMet =
        password.length > 0 &&
        confirmation.length > 0 &&
        password === confirmation;

    const strengthMetFlags = [
        minLengthMet,
        uppercaseMet,
        lowercaseMet,
        numberMet,
        specialMet,
    ];
    const score = strengthMetFlags.filter(Boolean).length;
    const maxScore = strengthMetFlags.length;
    const ratio = score / maxScore;

    let level: PasswordStrengthLevel = 'empty';

    if (password.length > 0) {
        if (score <= 2) {
            level = 'weak';
        } else if (score <= 4) {
            level = 'medium';
        } else {
            level = 'strong';
        }
    }

    const allStrengthMet = score === maxScore;

    return {
        requirements: [
            {
                key: 'minLength',
                label: 'Al menos 8 caracteres',
                met: minLengthMet,
            },
            {
                key: 'uppercase',
                label: 'Una letra mayúscula',
                met: uppercaseMet,
            },
            {
                key: 'lowercase',
                label: 'Una letra minúscula',
                met: lowercaseMet,
            },
            {
                key: 'number',
                label: 'Un número',
                met: numberMet,
            },
            {
                key: 'special',
                label: 'Un carácter especial (!@#$%)',
                met: specialMet,
            },
            {
                key: 'matches',
                label: 'Las contraseñas coinciden',
                met: matchesMet,
            },
        ],
        score,
        maxScore,
        ratio,
        level,
        allStrengthMet,
        matchesConfirmation: matchesMet,
        isReady: allStrengthMet && matchesMet,
    };
}
