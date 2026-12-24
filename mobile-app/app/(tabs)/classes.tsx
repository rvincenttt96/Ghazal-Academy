import React, { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Linking,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import * as Clipboard from 'expo-clipboard';
import { Award, CalendarCheck, Copy, Video } from 'lucide-react-native';
import { apiRequest } from '../../src/api/client';
import { PressScale } from '../../src/components/PressScale';
import { useToast } from '../../src/components/Toast';
import { colors, fontFamily, radius } from '../../src/theme/tokens';

type Segment = 'classes' | 'attendance' | 'grades';

export default function ClassesScreen() {
  const toast = useToast();
  const [segment, setSegment] = useState<Segment>('classes');
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const [classes, setClasses] = useState<any[]>([]);
  const [alocom, setAlocom] = useState<{ username: string; password: string } | null>(null);
  const [attendance, setAttendance] = useState<any[]>([]);
  const [grades, setGrades] = useState<any[]>([]);

  const load = useCallback(
    async (isRefresh = false) => {
      if (isRefresh) setRefreshing(true);
      try {
        const [cRes, aRes, gRes] = await Promise.all([
          apiRequest<any>('student.php?action=classes'),
          apiRequest<any>('student.php?action=attendance'),
          apiRequest<any>('student.php?action=report_card'),
        ]);
        setClasses(cRes.classes || []);
        setAlocom(cRes.alocom_login || null);
        setAttendance(aRes.attendance || []);
        setGrades(gRes.grades || []);
      } catch (err: any) {
        toast.show(err?.message || 'خطا در دریافت اطلاعات کلاس‌ها.', 'error');
      } finally {
        setLoading(false);
        setRefreshing(false);
      }
    },
    [toast]
  );

  useEffect(() => {
    load();
  }, [load]);

  const copyText = async (val: string, label: string) => {
    await Clipboard.setStringAsync(val);
    toast.show(`${label} کپی شد`, 'success');
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <View style={styles.topBar}>
        <Text style={styles.pageTitle}>کلاس‌ها و وضعیت تحصیلی</Text>
        <View style={styles.segRow}>
          {([
            ['classes', 'کلاس‌ها'],
            ['attendance', 'حضور و غیاب'],
            ['grades', 'کارنامه'],
          ] as Array<[Segment, string]>).map(([key, label]) => {
            const active = segment === key;
            return (
              <PressScale
                key={key}
                haptic
                onPress={() => setSegment(key)}
                style={[styles.segBtn, active && styles.segBtnActive]}
              >
                <Text style={[styles.segText, active && styles.segTextActive]}>{label}</Text>
              </PressScale>
            );
          })}
        </View>
      </View>

      <ScrollView
        contentContainerStyle={styles.scroll}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load(true)}
            tintColor={colors.primary}
            colors={[colors.primary]}
          />
        }
      >
        {loading ? (
          <View style={styles.center}>
            <ActivityIndicator size="large" color={colors.primary} />
          </View>
        ) : segment === 'classes' ? (
          classes.length ? (
            classes.map((cls) => (
              <View key={cls.id} style={styles.card}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{cls.title}</Text>
                  <Text style={styles.termTag}>{cls.term_title}</Text>
                </View>
                <Text style={styles.meta}>استاد: {cls.teacher_name}</Text>
                {cls.schedule ? <Text style={styles.meta}>برنامه: {cls.schedule}</Text> : null}

                {cls.online_link && alocom ? (
                  <View style={styles.alocomBox}>
                    <Text style={styles.alocomHead}>اطلاعات ورود کلاس آنلاین (الوکام)</Text>
                    <View style={styles.credRow}>
                      <PressScale
                        haptic
                        onPress={() => copyText(alocom.username, 'نام کاربری الوکام')}
                        style={styles.credPill}
                      >
                        <Copy size={14} color={colors.textSecondary} />
                        <Text style={styles.credVal}>{alocom.username}</Text>
                        <Text style={styles.credLbl}>کاربر:</Text>
                      </PressScale>

                      <PressScale
                        haptic
                        onPress={() => copyText(alocom.password, 'رمز الوکام')}
                        style={styles.credPill}
                      >
                        <Copy size={14} color={colors.textSecondary} />
                        <Text style={styles.credVal}>{alocom.password}</Text>
                        <Text style={styles.credLbl}>رمز:</Text>
                      </PressScale>
                    </View>

                    <PressScale
                      haptic
                      onPress={() => Linking.openURL(cls.online_link)}
                      style={styles.joinBtn}
                    >
                      <Video size={17} color={colors.white} />
                      <Text style={styles.joinText}>ورود به کلاس آنلاین</Text>
                    </PressScale>
                  </View>
                ) : null}
              </View>
            ))
          ) : (
            <Text style={styles.empty}>کلاس فعالی یافت نشد.</Text>
          )
        ) : segment === 'attendance' ? (
          attendance.length ? (
            attendance.map((item) => (
              <View key={item.class_id} style={styles.card}>
                <View style={styles.rowBetween}>
                  <Text style={styles.cardTitle}>{item.title}</Text>
                  <View style={styles.iconLabel}>
                    <CalendarCheck size={15} color={colors.emerald} />
                    <Text style={styles.pctText}>
                      {item.percent !== null ? `${item.percent}%` : '—'}
                    </Text>
                  </View>
                </View>
                <Text style={styles.meta}>
                  {item.term_title} · استاد: {item.teacher_name || '—'}
                </Text>
                <View style={styles.statLine}>
                  <Text style={[styles.statChip, { color: colors.emerald }]}>
                    حاضر: {item.present}
                  </Text>
                  <Text style={[styles.statChip, { color: colors.primary }]}>
                    غایب: {item.absent}
                  </Text>
                  {item.late > 0 ? (
                    <Text style={[styles.statChip, { color: colors.amber }]}>
                      تأخیر: {item.late}
                    </Text>
                  ) : null}
                </View>
              </View>
            ))
          ) : (
            <Text style={styles.empty}>سابقه حضور و غیاب ثبت نشده است.</Text>
          )
        ) : grades.length ? (
          grades.map((g) => (
            <View key={g.class_id} style={styles.card}>
              <View style={styles.rowBetween}>
                <Text style={styles.cardTitle}>{g.class_title}</Text>
                <View style={styles.iconLabel}>
                  <Award size={16} color={colors.amber} />
                  <Text style={styles.scoreVal}>
                    {g.is_submitted ? `${g.final_score} / 100` : 'در انتظار ثبت'}
                  </Text>
                </View>
              </View>
              <Text style={styles.meta}>
                {g.term_title} · استاد: {g.teacher_name || '—'}
              </Text>
              <View style={styles.statLine}>
                <Text style={styles.statChip}>کوییز: {g.quiz_total ?? 0}</Text>
                <Text style={styles.statChip}>فعالیت: {g.activity ?? 0}</Text>
                <Text style={styles.statChip}>حضور: {g.presence ?? 0}</Text>
              </View>
            </View>
          ))
        ) : (
          <Text style={styles.empty}>کارنامه‌ای ثبت نشده است.</Text>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  topBar: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 8 },
  pageTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 18,
    fontWeight: '700',
    textAlign: 'right',
    marginBottom: 12,
  },
  segRow: {
    flexDirection: 'row-reverse',
    gap: 8,
    backgroundColor: colors.surface,
    padding: 4,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  segBtn: {
    flex: 1,
    minHeight: 38,
    borderRadius: radius.sm,
    alignItems: 'center',
    justifyContent: 'center',
  },
  segBtnActive: { backgroundColor: colors.primary },
  segText: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 13,
  },
  segTextActive: { color: colors.white, fontWeight: '700' },
  scroll: { padding: 16, paddingBottom: 28 },
  center: { paddingVertical: 60, alignItems: 'center' },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 16,
    marginBottom: 12,
  },
  rowBetween: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 6,
  },
  cardTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 16,
    fontWeight: '700',
  },
  termTag: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12,
    backgroundColor: colors.surfaceElevated,
    paddingHorizontal: 10,
    paddingVertical: 3,
    borderRadius: radius.pill,
  },
  meta: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 13,
    textAlign: 'right',
    marginTop: 2,
  },
  alocomBox: {
    marginTop: 14,
    paddingTop: 12,
    borderTopWidth: 1,
    borderTopColor: colors.border,
  },
  alocomHead: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 12,
    textAlign: 'right',
    marginBottom: 8,
  },
  credRow: { flexDirection: 'row-reverse', gap: 8, marginBottom: 10 },
  credPill: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    backgroundColor: colors.bg,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    borderRadius: radius.sm,
    paddingVertical: 9,
    paddingHorizontal: 8,
  },
  credLbl: { color: colors.textMuted, fontFamily: fontFamily.regular, fontSize: 11.5 },
  credVal: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 13,
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  joinBtn: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    backgroundColor: colors.emerald,
    borderRadius: radius.md,
    minHeight: 44,
  },
  joinText: {
    color: colors.white,
    fontFamily: fontFamily.regular,
    fontSize: 14,
    fontWeight: '700',
  },
  iconLabel: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  pctText: {
    color: colors.emerald,
    fontFamily: fontFamily.regular,
    fontSize: 14,
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  scoreVal: {
    color: colors.amber,
    fontFamily: fontFamily.regular,
    fontSize: 14,
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  statLine: {
    flexDirection: 'row-reverse',
    gap: 14,
    marginTop: 10,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: colors.border,
  },
  statChip: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12.5,
    fontVariant: ['tabular-nums'],
  },
  empty: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    textAlign: 'center',
    marginTop: 48,
    fontSize: 14,
  },
});
