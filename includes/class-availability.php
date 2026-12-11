<?php
namespace LucumaCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cálculo de horarios libres: horario semanal − fechas bloqueadas − ocupado en Google − reservas locales.
 */
class Availability {

	public static function tz() {
		try {
			return new \DateTimeZone( Settings::get()['timezone'] );
		} catch ( \Exception $e ) {
			return wp_timezone();
		}
	}

	/** "09:00-13:00, 14:00-18:00" → [[540, 780], [840, 1080]] (minutos desde medianoche). */
	public static function parse_ranges( $str ) {
		$out = array();
		if ( preg_match_all( '/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', (string) $str, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $r ) {
				$a = (int) $r[1] * 60 + (int) $r[2];
				$b = (int) $r[3] * 60 + (int) $r[4];
				if ( $b > $a && $b <= 24 * 60 ) {
					$out[] = array( $a, $b );
				}
			}
		}
		return $out;
	}

	/** Fechas bloqueadas: una por línea (AAAA-MM-DD) o rangos AAAA-MM-DD..AAAA-MM-DD. */
	public static function blocked_dates() {
		$out = array();
		foreach ( preg_split( '/\R/', (string) Settings::get()['blocked'] ) as $line ) {
			if ( ! preg_match( '/^\s*(\d{4}-\d{2}-\d{2})(?:\s*(?:\.\.|a|al|-{1,2}|–)\s*(\d{4}-\d{2}-\d{2}))?/u', $line, $m ) ) {
				continue;
			}
			$a = $m[1];
			$b = isset( $m[2] ) && $m[2] ? $m[2] : $a;
			if ( $b < $a ) {
				list( $a, $b ) = array( $b, $a );
			}
			try {
				$d   = new \DateTimeImmutable( $a );
				$end = new \DateTimeImmutable( $b );
			} catch ( \Exception $e ) {
				continue;
			}
			for ( $i = 0; $d <= $end && $i < 400; $i++, $d = $d->modify( '+1 day' ) ) {
				$out[ $d->format( 'Y-m-d' ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * Horarios libres (timestamps de inicio) entre dos fechas del negocio, ambas incluidas.
	 *
	 * @param int $duration Minutos del servicio (0 = duración por defecto).
	 * @return int[]|\WP_Error
	 */
	public static function slots( $from_date, $to_date, $use_cache = true, $duration = 0 ) {
		$s    = Settings::get();
		$tz   = self::tz();
		$dur  = (int) $duration ?: (int) $s['duration'];
		$step = (int) $s['step'];
		$buf  = (int) $s['buffer'] * 60;

		$now      = time();
		$earliest = $now + (int) $s['min_notice'] * HOUR_IN_SECONDS;
		$latest   = $now + (int) $s['max_days'] * DAY_IN_SECONDS;

		try {
			$from = new \DateTimeImmutable( $from_date . ' 00:00:00', $tz );
			$to   = ( new \DateTimeImmutable( $to_date . ' 00:00:00', $tz ) )->modify( '+1 day' );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'lc_date', 'Fecha no válida.' );
		}

		$blocked    = self::blocked_dates();
		$candidates = array();

		for ( $d = $from; $d < $to; $d = $d->modify( '+1 day' ) ) {
			if ( isset( $blocked[ $d->format( 'Y-m-d' ) ] ) ) {
				continue;
			}
			foreach ( self::parse_ranges( $s['hours'][ $d->format( 'w' ) ] ?? '' ) as $range ) {
				for ( $m = $range[0]; $m + $dur <= $range[1]; $m += $step ) {
					$st = $d->setTime( intdiv( $m, 60 ), $m % 60 )->getTimestamp();
					if ( $st >= $earliest && $st <= $latest ) {
						$candidates[] = $st;
					}
				}
			}
		}

		if ( ! $candidates ) {
			return array();
		}

		$busy = self::busy( min( $candidates ) - $buf, max( $candidates ) + $dur * 60 + $buf, $use_cache );
		if ( is_wp_error( $busy ) ) {
			return $busy;
		}

		$free = array();
		foreach ( array_unique( $candidates ) as $st ) {
			$en = $st + $dur * 60;
			foreach ( $busy as $b ) {
				if ( $st < $b[1] + $buf && $en > $b[0] - $buf ) {
					continue 2;
				}
			}
			$free[] = $st;
		}
		sort( $free );
		return $free;
	}

	/** Intervalos ocupados: reservas locales + Google (si está conectado). */
	public static function busy( $from_ts, $to_ts, $use_cache = true ) {
		$busy = Bookings::busy( $from_ts, $to_ts );

		if ( ! Google::is_connected() ) {
			return $busy;
		}

		$s   = Settings::get();
		$cal = array_filter( array_map( 'trim', explode( ',', $s['busy_calendars'] ) ) );
		if ( ! $cal ) {
			$cal = array( $s['calendar_id'] );
		}

		$key    = 'lucuma_cal_fb_' . md5( implode( ',', $cal ) . '|' . $from_ts . '|' . $to_ts );
		$google = $use_cache ? get_transient( $key ) : false;
		if ( false === $google ) {
			$google = Google::freebusy( $from_ts, $to_ts, $cal );
			if ( is_wp_error( $google ) ) {
				return $google;
			}
			set_transient( $key, $google, 2 * MINUTE_IN_SECONDS );
		}
		return array_merge( $busy, $google );
	}
}
