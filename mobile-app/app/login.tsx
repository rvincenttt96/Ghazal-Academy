import React, { useState } from 'react';
import {
  ActivityIndicator,
  Image,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Lock, User } from 'lucide-react-native';
import { useAuth } from '../src/context/AuthContext';
import { useToast } from '../src/components/Toast';
import { PressScale } from '../src/components/PressScale';
import { colors, fontFamily, radius } from '../src/theme/tokens';

export default function LoginScreen() {
  const { login } = useAuth();
  const toast = useToast();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async () => {
    if (!username.trim() || !password) {
      toast.show('لطفاً نام کاربری و رمز عبور را وارد کنید.', 'error');
      return;
    }
    setSubmitting(true);
    try {
      await login(username, password);
      toast.show('خوش آمدید!', 'success');
    } catch (err: any) {
      toast.show(err?.message || 'ورود ناموفق بود.', 'error');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView
        style={styles.flex}
        behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
      >
        <ScrollView
          contentContainerStyle={styles.scroll}
          keyboardShouldPersistTaps="handled"
        >
          <View style={styles.brand}>
            <View style={styles.logoWrap}>
              <Image
                source={require('../assets/icon.png')}
                style={styles.logo}
                resizeMode="contain"
              />
            </View>
            <Text style={styles.title}>آموزشگاه زبان غزال</Text>
            <Text style={styles.subtitle}>ورود به پنل دانش‌آموز</Text>
          </View>

          <View style={styles.card}>
            <Text style={styles.label}>کد پرونده (نام کاربری)</Text>
            <View style={styles.inputWrap}>
              <User size={18} color={colors.textMuted} />
              <TextInput
                value={username}
                onChangeText={setUsername}
                placeholder="مثال: 1849"
                placeholderTextColor={colors.textMuted}
                autoCapitalize="none"
                autoCorrect={false}
                returnKeyType="next"
                style={[styles.input, styles.ltrInput]}
              />
            </View>

            <Text style={[styles.label, { marginTop: 16 }]}>رمز عبور</Text>
            <View style={styles.inputWrap}>
              <Lock size={18} color={colors.textMuted} />
              <TextInput
                value={password}
                onChangeText={setPassword}
                placeholder="••••••••"
                placeholderTextColor={colors.textMuted}
                secureTextEntry
                autoCapitalize="none"
                returnKeyType="done"
                onSubmitEditing={handleSubmit}
                style={[styles.input, styles.ltrInput]}
              />
            </View>

            <PressScale
              haptic
              disabled={submitting}
              onPress={handleSubmit}
              style={[styles.submitBtn, submitting && styles.submitDisabled]}
            >
              {submitting ? (
                <ActivityIndicator color={colors.white} />
              ) : (
                <Text style={styles.submitText}>ورود به پنل</Text>
              )}
            </PressScale>
          </View>

          <Text style={styles.footerNote}>
            نسخه آزمایشی دانش‌آموز · panel.ghazalify.com
          </Text>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: {
    flex: 1,
    backgroundColor: colors.bg,
  },
  flex: {
    flex: 1,
  },
  scroll: {
    flexGrow: 1,
    justifyContent: 'center',
    paddingHorizontal: 20,
    paddingVertical: 28,
  },
  brand: {
    alignItems: 'center',
    marginBottom: 28,
  },
  logoWrap: {
    width: 76,
    height: 76,
    borderRadius: 22,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
    overflow: 'hidden',
  },
  logo: {
    width: 62,
    height: 62,
  },
  title: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 22,
    fontWeight: '700',
  },
  subtitle: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 14,
    marginTop: 4,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.xl,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 20,
  },
  label: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 13.5,
    textAlign: 'right',
    writingDirection: 'rtl',
    marginBottom: 8,
  },
  inputWrap: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    gap: 10,
    backgroundColor: colors.bg,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    borderRadius: radius.md,
    paddingHorizontal: 14,
    minHeight: 50,
  },
  input: {
    flex: 1,
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 16,
    paddingVertical: 10,
  },
  ltrInput: {
    textAlign: 'left',
    writingDirection: 'ltr',
  },
  submitBtn: {
    marginTop: 22,
    backgroundColor: colors.primary,
    borderRadius: radius.md,
    minHeight: 50,
    alignItems: 'center',
    justifyContent: 'center',
  },
  submitDisabled: {
    opacity: 0.65,
  },
  submitText: {
    color: colors.white,
    fontFamily: fontFamily.regular,
    fontSize: 16,
    fontWeight: '700',
  },
  footerNote: {
    marginTop: 24,
    textAlign: 'center',
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 12,
  },
});
