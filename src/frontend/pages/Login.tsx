import React, { useState } from 'react';
import { useNavigate, Link, useSearchParams } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { useTranslation } from 'react-i18next';
import '@fontsource/google-sans/latin-500.css';
import '@fontsource/google-sans/latin-ext-500.css';
import googleSignInLogo from '../assets/google-sign-in.png';

const providerLabels = {
  google: 'login.socialGoogle',
  microsoft: 'login.socialMicrosoft',
  seznam: 'login.socialSeznam',
} as const;
type SocialProvider = keyof typeof providerLabels;
const providerIcons: Record<SocialProvider, React.ReactNode> = {
  google: (
    <img src={googleSignInLogo} alt="" height="20" className="flex-shrink-0" />
  ),
  microsoft: (
    <svg aria-hidden="true" focusable="false" width="21" height="21" viewBox="0 0 21 21" className="flex-shrink-0">
      <rect x="1" y="1" width="9" height="9" fill="#f25022" />
      <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
      <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
      <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
    </svg>
  ),
  seznam: (
    <svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 36 36" fill="currentColor" className="flex-shrink-0">
      {/* Official Seznam sign-in symbol. */}
      <path d="M1.787 36c6.484 0 32.915-3.09 32.915-11.363 0-5.04-6.752-7.444-9.526-8.25-5.286-1.533-9.574-3.115-9.574-4.502 0-1.386 3.004-1.677 6.229-2.39 4.295-.95 6.102-1.474 6.102-3.758 0-1.488-1.143-3.304-1.724-4.086C25.195.288 25.034 0 24.703 0c-.716 0-.15.927-8.231 2.29-5.119.863-11.932 3.168-11.932 7.836 0 4.667 6.092 6.833 12.192 9.041 6.286 2.275 11.542 3.106 11.542 6.735 0 5.788-24.84 9.441-26.45 9.709-.753.125-.63.389-.038.389z" />
    </svg>
  ),
};
const providerContent = document.querySelector('meta[name="social-providers"]')?.getAttribute('content');
if (!providerContent) throw new Error('Missing social provider configuration');
const parsedProviders: unknown = JSON.parse(providerContent);
if (!Array.isArray(parsedProviders) || !parsedProviders.every(
  (provider): provider is SocialProvider => typeof provider === 'string' && Object.prototype.hasOwnProperty.call(providerLabels, provider),
)) throw new Error('Invalid social provider configuration');
const socialProviders: SocialProvider[] = parsedProviders;

const Login: React.FC = () => {
  const { t, i18n } = useTranslation();
  const [searchParams] = useSearchParams();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [touched, setTouched] = useState<{ email?: boolean; password?: boolean }>({});
  const { login, error, clearError } = useAuth();
  const navigate = useNavigate();

  const handleBlur = (field: 'email' | 'password') => {
    setTouched({ ...touched, [field]: true });
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    clearError();

    try {
      await login(email, password);
      navigate('/');
    } catch {
      // Error is already set in context
    } finally {
      setLoading(false);
    }
  };

  const isEmailValid = email && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
  const isPasswordValid = password && password.length >= 8;
  const isFormValid = isEmailValid && isPasswordValid;

  return (
    <div className="min-vh-100 d-flex align-items-center justify-content-center" style={{ backgroundColor: '#f8f9fa' }}>
      <div className="container">
        <div className="row justify-content-center">
          <div className="col-md-6 col-lg-5">
            <div className="card shadow-sm">
              <div className="card-body p-5">
                <h1 className="card-title text-center mb-4">{t('login.title')}</h1>

                {searchParams.get('social') === 'confirm' && (
                  <div className="alert alert-info" role="status">{t('login.socialConfirm')}</div>
                )}
                {searchParams.get('social') === 'failed' && (
                  <div className="alert alert-danger" role="alert">{t('login.socialFailed')}</div>
                )}
                {error && (
                  <div className="alert alert-danger alert-dismissible fade show" role="alert">
                    {error}
                    <button type="button" className="btn-close" onClick={clearError}></button>
                  </div>
                )}

                <form onSubmit={handleSubmit}>
                  <div className="mb-3">
                    <label htmlFor="email" className="form-label">
                      {t('common.email')}
                    </label>
                    <input
                      type="email"
                      className={`form-control ${touched.email && !isEmailValid ? 'is-invalid' : ''}`}
                      id="email"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      onBlur={() => handleBlur('email')}
                      placeholder={t('common.emailPlaceholder')}
                      disabled={loading}
                    />
                    {touched.email && !isEmailValid && (
                      <div className="invalid-feedback d-block">{t('common.invalidEmail')}</div>
                    )}
                  </div>

                  <div className="mb-3">
                    <label htmlFor="password" className="form-label">
                      {t('common.password')}
                    </label>
                    <input
                      type="password"
                      className={`form-control ${touched.password && !isPasswordValid ? 'is-invalid' : ''}`}
                      id="password"
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      onBlur={() => handleBlur('password')}
                      placeholder={t('login.passwordPlaceholder')}
                      disabled={loading}
                    />
                    {touched.password && !isPasswordValid && (
                      <div className="invalid-feedback d-block">{t('common.passwordMin')}</div>
                    )}
                  </div>

                  <div className="d-grid gap-2 mb-3">
                    <button
                      type="submit"
                      className="btn btn-primary btn-lg"
                      disabled={!isFormValid || loading}
                    >
                      {loading ? (
                        <>
                          <span className="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                          {t('login.submitting')}
                        </>
                      ) : (
                        t('login.submit')
                      )}
                    </button>
                  </div>
                </form>

                {socialProviders.length > 0 && (
                  <div className="d-grid gap-2 mb-3">
                    {socialProviders.map((provider) => (
                      <a key={provider} className={`btn d-inline-flex align-items-center justify-content-center social-login-${provider}`}
                        href={`/auth/${provider}/redirect?lang=${encodeURIComponent(i18n.resolvedLanguage ?? i18n.language)}`}>
                        {providerIcons[provider]}
                        {t(providerLabels[provider])}
                      </a>
                    ))}
                  </div>
                )}

                <div className="text-center">
                  <p className="mb-2">
                    <Link to="/forgot-password" className="text-decoration-none">
                      {t('login.forgotPassword')}
                    </Link>
                  </p>
                  <p>
                    {t('login.noAccount')}{' '}
                    <Link to="/register" className="text-decoration-none">
                      {t('login.registerHere')}
                    </Link>
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};

export default Login;
