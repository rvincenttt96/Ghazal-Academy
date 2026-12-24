import React, { createContext, useCallback, useContext, useRef, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import Animated, {
  Easing,
  ReduceMotion,
  useAnimatedStyle,
  useSharedValue,
  withTiming,
} from 'react-native-reanimated';
import * as Haptics from 'expo-haptics';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, fontFamily, radius } from '../theme/tokens';

type ToastKind = 'info' | 'success' | 'error';

interface ToastContextValue {
  show: (message: string, kind?: ToastKind) => void;
}

const ToastContext = createContext<ToastContextValue>({ show: () => {} });
const EASE_OUT = Easing.bezier(0.23, 1, 0.32, 1);

export function ToastProvider({ children }: { children: React.ReactNode }) {
  const insets = useSafeAreaInsets();
  const [msg, setMsg] = useState('');
  const [kind, setKind] = useState<ToastKind>('info');
  const [visible, setVisible] = useState(false);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  const opacity = useSharedValue(0);
  const translateY = useSharedValue(12);

  const show = useCallback(
    (message: string, nextKind: ToastKind = 'info') => {
      setMsg(message);
      setKind(nextKind);
      setVisible(true);
      opacity.set(withTiming(1, { duration: 180, easing: EASE_OUT, reduceMotion: ReduceMotion.System }));
      translateY.set(withTiming(0, { duration: 180, easing: EASE_OUT, reduceMotion: ReduceMotion.System }));

      if (nextKind === 'success') {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(() => {});
      } else if (nextKind === 'error') {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error).catch(() => {});
      }

      if (timerRef.current) clearTimeout(timerRef.current);
      timerRef.current = setTimeout(() => {
        opacity.set(withTiming(0, { duration: 160, easing: EASE_OUT, reduceMotion: ReduceMotion.System }));
        translateY.set(withTiming(12, { duration: 160, easing: EASE_OUT, reduceMotion: ReduceMotion.System }));
        setTimeout(() => setVisible(false), 180);
      }, 2400);
    },
    [opacity, translateY]
  );

  const animStyle = useAnimatedStyle(() => ({
    opacity: opacity.get(),
    transform: [{ translateY: translateY.get() }],
  }));

  const borderColor =
    kind === 'success'
      ? colors.emeraldBorder
      : kind === 'error'
      ? colors.primaryBorder
      : colors.borderStrong;

  return (
    <ToastContext.Provider value={{ show }}>
      {children}
      {visible && (
        <View
          pointerEvents="none"
          style={[styles.wrap, { bottom: Math.max(insets.bottom + 76, 88) }]}
        >
          <Animated.View style={[styles.toast, { borderColor }, animStyle]}>
            <Text style={styles.text}>{msg}</Text>
          </Animated.View>
        </View>
      )}
    </ToastContext.Provider>
  );
}

export function useToast() {
  return useContext(ToastContext);
}

const styles = StyleSheet.create({
  wrap: {
    position: 'absolute',
    left: 16,
    right: 16,
    alignItems: 'center',
    zIndex: 999,
  },
  toast: {
    backgroundColor: '#162033',
    borderWidth: 1,
    borderRadius: radius.md,
    paddingHorizontal: 16,
    paddingVertical: 12,
    maxWidth: 380,
    width: '100%',
  },
  text: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 13.5,
    textAlign: 'right',
    writingDirection: 'rtl',
  },
});
