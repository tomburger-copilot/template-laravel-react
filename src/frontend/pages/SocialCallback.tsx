import { useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useAuth } from '../context/AuthContext';

const SocialCallback = () => {
  const { completeSocialLogin, loading } = useAuth();
  const { t } = useTranslation();
  const navigate = useNavigate();
  const started = useRef(false);

  useEffect(() => {
    if (loading || started.current) return;
    started.current = true;
    completeSocialLogin()
      .then(() => navigate('/', { replace: true }))
      .catch(() => navigate('/login?social=failed', { replace: true }));
  }, [completeSocialLogin, loading, navigate]);

  return <div className="text-center p-5" role="status">{t('login.socialCompleting')}</div>;
};

export default SocialCallback;
