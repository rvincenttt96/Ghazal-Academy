import React from 'react';
import { Linking, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { MessageCircle } from 'lucide-react-native';
import { PressScale } from '../../src/components/PressScale';
import { colors, fontFamily, radius } from '../../src/theme/tokens';

export default function MessagesScreen() {
  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <View style={styles.head}>
        <Text style={styles.pageTitle}>پیام‌رسان غزال</Text>
      </View>

      <View style={styles.body}>
        <View style={styles.card}>
          <View style={styles.iconWrap}>
            <MessageCircle size={28} color={colors.primary} />
          </View>
          <Text style={styles.title}>پیام‌رسان نیتیو (پله ۳)</Text>
          <Text style={styles.desc}>
            گفت‌وگوی زنده کلاس‌ها، چت خصوصی، ضبط و پخش ویس نیتیو و اعلان‌های فوری در پله بعدی مستقیم به API پیام‌رسان متصل می‌شود.
          </Text>
          <PressScale
            haptic
            onPress={() => Linking.openURL('https://panel.ghazalify.com/dashboard/student/messages.php')}
            style={styles.btn}
          >
            <Text style={styles.btnText}>باز کردن پیام‌رسان در وب</Text>
          </PressScale>
        </View>
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  head: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 8 },
  pageTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 18,
    fontWeight: '700',
    textAlign: 'right',
  },
  body: { flex: 1, padding: 16, justifyContent: 'center' },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.xl,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 24,
    alignItems: 'center',
  },
  iconWrap: {
    width: 60,
    height: 60,
    borderRadius: 18,
    backgroundColor: colors.primarySoft,
    borderWidth: 1,
    borderColor: colors.primaryBorder,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
  },
  title: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 17,
    fontWeight: '700',
    marginBottom: 8,
  },
  desc: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 13.5,
    textAlign: 'center',
    lineHeight: 22,
    marginBottom: 20,
  },
  btn: {
    backgroundColor: colors.primary,
    borderRadius: radius.md,
    paddingHorizontal: 20,
    minHeight: 46,
    alignItems: 'center',
    justifyContent: 'center',
    width: '100%',
  },
  btnText: {
    color: colors.white,
    fontFamily: fontFamily.regular,
    fontSize: 14,
    fontWeight: '700',
  },
});
