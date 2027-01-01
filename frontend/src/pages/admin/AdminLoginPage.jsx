import React, { useState } from 'react';
import { useNavigate, Link } from 'react-router-dom';
import { BookOpen, Shield, KeyRound, Mail, ArrowRight, AlertCircle } from 'lucide-react';
import '../../styles/admin.css';
import { loginUser, verifyTwoFactorCode, requestPasswordReset, resetPassword } from '../../services/api';

export default function AdminLoginPage() {
  const navigate = useNavigate();
  const [email, setEmail] = useState('dipanshu150206@gmail.com');
  const [password, setPassword] = useState('Akal@123');
  const [challenge, setChallenge] = useState(null);
  const [code, setCode] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [forgotPassword, setForgotPassword] = useState(false);
  const [resetStep, setResetStep] = useState('request');
  const [resetCode, setResetCode] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [success, setSuccess] = useState(null);

  const navigateToDashboard = (user) => {
    if (user?.role === 'super_admin') {
      navigate('/admin/super');
    } else {
      navigate('/admin/department');
    }
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError(null);

    try {
      const res = await loginUser({ email: email.trim(), password });

      if (res.requires_two_factor) {
        setChallenge(res);
        return;
      }

      navigateToDashboard(res.user);
    } catch (err) {
      console.error(err);
      setError(err.response?.data?.message || 'Invalid email or password. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const handleVerify = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError(null);

    try {
      const session = await verifyTwoFactorCode(challenge.challenge_token, code.trim());
      navigateToDashboard(session.user);
    } catch (err) {
      setError(err.response?.data?.message || 'Could not verify the authentication code.');
    } finally {
      setLoading(false);
    }
  };

  const setDemoCredentials = (role) => {
    if (role === 'super') {
      setEmail('dipanshu150206@gmail.com');
      setPassword('Akal@123');
    } else {
      setEmail('deptadmin@akal.ac.in');
      setPassword('Akal@123');
    }
  };

  const handleRequestPasswordReset = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError(null);
    setSuccess(null);

    try {
      const res = await requestPasswordReset(email.trim());
      setResetStep('reset');
      setSuccess(res.message || 'If an administrator account exists, a reset code has been sent.');
    } catch (err) {
      setError(err.response?.data?.message || 'Could not send the password reset code.');
    } finally {
      setLoading(false);
    }
  };

  const handleResetPassword = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError(null);
    setSuccess(null);

    if (newPassword !== confirmPassword) {
      setError('Passwords do not match.');
      setLoading(false);
      return;
    }

    try {
      const res = await resetPassword({
        email: email.trim(),
        code: resetCode.trim(),
        password: newPassword,
        password_confirmation: confirmPassword,
      });
      setSuccess(res.message || 'Your password has been reset.');
      setPassword(newPassword);
      setResetStep('done');
    } catch (err) {
      setError(err.response?.data?.message || 'Could not reset your password.');
    } finally {
      setLoading(false);
    }
  };

  const closeForgotPassword = () => {
    setForgotPassword(false);
    setResetStep('request');
    setResetCode('');
    setNewPassword('');
    setConfirmPassword('');
    setError(null);
    setSuccess(null);
  };

  return (
    <div className="admin-login-page">
      <div className="login-card">
        <div className="login-brand">
          <div className="login-brand-icon">
            <BookOpen size={24} />
          </div>
          <div className="login-brand-text">
            <h2>Akal University</h2>
            <span>Department Management CMS Portal</span>
          </div>
        </div>

        {error && (
          <div className="login-alert">
            <AlertCircle size={16} />
            <span>{error}</span>
          </div>
        )}

        {success && (
          <div className="login-success">
            <Shield size={16} />
            <span>{success}</span>
          </div>
        )}

        {forgotPassword ? (
          <div className="password-reset-panel">
            <h3>Forgot password</h3>
            {resetStep === 'request' && (
              <form onSubmit={handleRequestPasswordReset} className="login-form">
                <p>Enter your administrator email address. We will send you a 6-digit reset code.</p>
                <div className="login-form-group">
                  <label htmlFor="reset-email">Administrative Email Address</label>
                  <div className="login-input-wrapper">
                    <Mail size={16} className="login-input-icon" />
                    <input
                      id="reset-email"
                      type="email"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      required
                      autoFocus
                    />
                  </div>
                </div>
                <button type="submit" className="btn-primary login-submit-btn" disabled={loading}>
                  <Mail size={16} />
                  <span>{loading ? 'Sending...' : 'Send reset code'}</span>
                  <ArrowRight size={15} />
                </button>
              </form>
            )}

            {resetStep === 'reset' && (
              <form onSubmit={handleResetPassword} className="login-form">
                <p>Enter the code sent to <strong>{email.trim()}</strong> and choose a new password.</p>
                <div className="login-form-group">
                  <label htmlFor="reset-code">Reset code</label>
                  <div className="login-input-wrapper">
                    <KeyRound size={16} className="login-input-icon" />
                    <input
                      id="reset-code"
                      type="text"
                      inputMode="numeric"
                      pattern="[0-9]{6}"
                      maxLength={6}
                      value={resetCode}
                      onChange={(e) => setResetCode(e.target.value)}
                      required
                      autoFocus
                    />
                  </div>
                </div>
                <div className="login-form-group">
                  <label htmlFor="new-password">New password</label>
                  <div className="login-input-wrapper">
                    <KeyRound size={16} className="login-input-icon" />
                    <input
                      id="new-password"
                      type="password"
                      minLength={8}
                      value={newPassword}
                      onChange={(e) => setNewPassword(e.target.value)}
                      required
                    />
                  </div>
                </div>
                <div className="login-form-group">
                  <label htmlFor="confirm-password">Confirm new password</label>
                  <div className="login-input-wrapper">
                    <KeyRound size={16} className="login-input-icon" />
                    <input
                      id="confirm-password"
                      type="password"
                      minLength={8}
                      value={confirmPassword}
                      onChange={(e) => setConfirmPassword(e.target.value)}
                      required
                    />
                  </div>
                </div>
                <button type="submit" className="btn-primary login-submit-btn" disabled={loading}>
                  <Shield size={16} />
                  <span>{loading ? 'Resetting...' : 'Reset password'}</span>
                  <ArrowRight size={15} />
                </button>
              </form>
            )}

            {resetStep === 'done' && (
              <button type="button" className="btn-primary login-submit-btn" onClick={closeForgotPassword}>
                <Shield size={16} />
                <span>Back to sign in</span>
              </button>
            )}

            {resetStep !== 'done' && (
              <button type="button" className="two-factor-back" onClick={closeForgotPassword}>
                Back to sign in
              </button>
            )}
          </div>
        ) : challenge ? (
          <div className="two-factor-panel">
            <h3>Check your email</h3>
            <p>We sent a 6-digit verification code to <strong>{email.trim()}</strong>. It expires in 5 minutes.</p>
            <form onSubmit={handleVerify} className="login-form">
              <div className="login-form-group">
                <label htmlFor="two-factor-code">Email verification code</label>
                <div className="login-input-wrapper">
                  <KeyRound size={16} className="login-input-icon" />
                  <input
                    id="two-factor-code"
                    type="text"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    pattern="[0-9]{6}"
                    value={code}
                    onChange={(e) => setCode(e.target.value)}
                    required
                    autoFocus
                  />
                </div>
              </div>
              <button type="submit" className="btn-primary login-submit-btn" disabled={loading}>
                <Shield size={16} />
                <span>{loading ? 'Verifying...' : 'Verify and sign in'}</span>
                <ArrowRight size={15} />
              </button>
            </form>
            <button type="button" className="two-factor-back" onClick={() => {
              setChallenge(null);
              setCode('');
              setError(null);
            }}>
              Back to sign in
            </button>
          </div>
        ) : (
          <>
            <form onSubmit={handleSubmit} className="login-form">
              <div className="login-form-group">
                <label htmlFor="login-email">Administrative Email Address</label>
                <div className="login-input-wrapper">
                  <Mail size={16} className="login-input-icon" />
                  <input
                    id="login-email"
                    type="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="admin@akal.ac.in"
                    required
                  />
                </div>
              </div>

              <div className="login-form-group">
                <label htmlFor="login-password">Password</label>
                <div className="login-input-wrapper">
                  <KeyRound size={16} className="login-input-icon" />
                  <input
                    id="login-password"
                    type="password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    required
                  />
                </div>
                <button
                  type="button"
                  className="forgot-password-link"
                  onClick={() => {
                    setForgotPassword(true);
                    setResetStep('request');
                    setError(null);
                    setSuccess(null);
                  }}
                >
                  Forgot password?
                </button>
              </div>

              <button
                type="submit"
                className="btn-primary login-submit-btn"
                disabled={loading}
              >
                <Shield size={16} />
                <span>{loading ? 'Authenticating...' : 'Sign in to Dashboard'}</span>
                <ArrowRight size={15} />
              </button>
            </form>

            {/* Quick Demo Credentials Bar */}
            <div className="login-demo">
              <span className="login-demo-label">Quick Demo Logins:</span>
              <div className="login-demo-buttons">
                <button
                  type="button"
                  className="btn-secondary login-demo-btn"
                  onClick={() => setDemoCredentials('super')}
                >
                  Super Admin
                </button>
                <button
                  type="button"
                  className="btn-secondary login-demo-btn"
                  onClick={() => setDemoCredentials('dept')}
                >
                  Dept Admin (CSE)
                </button>
              </div>
            </div>
          </>
        )}

        <div className="login-footer">
          <Link to="/departments" className="login-return-link">
            ← Return to Public University Portal
          </Link>
        </div>
      </div>
    </div>
  );
}
