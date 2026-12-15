import EmailOtpChallenge, { type EmailOtpChallengeProps } from '@/Pages/Auth/EmailOtpChallenge';

export default function AdminTwoFactorChallenge(props: EmailOtpChallengeProps) {
    return <EmailOtpChallenge {...props} />;
}
